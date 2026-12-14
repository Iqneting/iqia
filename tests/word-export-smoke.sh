#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
trap 'kill "$server" 2>/dev/null || true; rm -rf "$tmp"' EXIT
cp document-export.php "$tmp/document-export.php"
cat > "$tmp/auth.php" <<'PHP'
<?php
session_start();
$_SESSION['company_id']=1;
$_SESSION['user_id']=2;
function iqia_require_user(): void {}
function iqia_db(): PDO {
 static $db=null;
 return $db??=new PDO('sqlite:'.__DIR__.'/fixtures.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
PHP
cat > "$tmp/seed.php" <<'PHP'
<?php
$db=new PDO('sqlite:'.__DIR__.'/fixtures.sqlite');
$db->exec('CREATE TABLE iqia_pdf_artifacts (id INTEGER,company_id INTEGER,user_id INTEGER,title TEXT,pdf BLOB)');
$db->exec('CREATE TABLE iqia_pdf_jobs (id INTEGER,company_id INTEGER,user_id INTEGER,artifact_id INTEGER,evidence_json TEXT)');
$stream="BT /F2 18 Tf 0 0 0 rg 1 0 0 1 42 700 Tm (Titulo de prueba) Tj ET\nBT /F1 11 Tf 0 0 0 rg 1 0 0 1 42 660 Tm (Texto editable) Tj ET\n";
$pdf="%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 1 /Kids [4 0 R] >>\nendobj\n3 0 obj\n<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream\nendobj\n4 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 3 0 R >>\nendobj\n%%EOF\n";
// Four-page legacy PDF exercises page ordering and explicit Word page breaks.
$multi="%PDF-1.4\n";
for($p=1;$p<=4;$p++){
 $content="BT /F2 18 Tf 0 0 0 rg 1 0 0 1 42 700 Tm (Pagina $p) Tj ET\\n";
 $multi.=($p*2-1)." 0 obj\\n<< /Length ".strlen($content)." >>\\nstream\\n".$content."endstream\\nendobj\\n";
 $multi.=($p*2)." 0 obj\\n<< /Type /Page /Contents ".($p*2-1)." 0 R >>\\nendobj\\n";
}
$multi.="%%EOF\\n";
$q=$db->prepare('INSERT INTO iqia_pdf_artifacts VALUES (?,?,?,?,?)');
$q->execute([1,1,2,'Documento antiguo',$pdf]);
$q->execute([2,1,2,'Documento nuevo',$pdf]);
$q->execute([3,1,2,'Documento cuatro paginas',$multi]);
$plan=['pages'=>[['heading'=>'Primera pagina','summary'=>'Resumen editable','cards'=>[['heading'=>'Seccion A','body'=>'Contenido A'],['heading'=>'Seccion B','body'=>'Contenido B']],'takeaway'=>'Conclusion A'],['heading'=>'Segunda pagina','summary'=>'Otro resumen','cards'=>[['heading'=>'Seccion C','body'=>'Contenido C'],['heading'=>'Seccion D','body'=>'Contenido D']],'takeaway'=>'Conclusion B']]];
$q=$db->prepare('INSERT INTO iqia_pdf_jobs VALUES (1,1,2,2,?)');
$q->execute([json_encode(['plan'=>$plan],JSON_THROW_ON_ERROR)]);
PHP
php "$tmp/seed.php"
php -S 127.0.0.1:18976 -t "$tmp" > "$tmp/server.log" 2>&1 &
server=$!
for i in {1..30}; do if curl -sf "http://127.0.0.1:18976/document-export.php?artifact_id=1&format=docx" -o "$tmp/old.docx"; then break; fi; sleep 0.2; done
curl -fsS "http://127.0.0.1:18976/document-export.php?artifact_id=2&format=docx" -o "$tmp/new.docx"
curl -fsS "http://127.0.0.1:18976/document-export.php?artifact_id=3&format=docx" -o "$tmp/four.docx"
for name in old new four; do
 unzip -t "$tmp/$name.docx" | grep -q 'No errors detected'
 unzip -p "$tmp/$name.docx" word/document.xml > "$tmp/$name.xml"
 php -r '$d=new DOMDocument();if(!$d->load($argv[1]))exit(1);' "$tmp/$name.xml"
done
grep -q 'Titulo de prueba' "$tmp/old.xml"
grep -q 'Texto editable' "$tmp/old.xml"
grep -q 'Primera pagina' "$tmp/new.xml"
grep -q 'Segunda pagina' "$tmp/new.xml"
grep -q 'w:type="page"' "$tmp/new.xml"
grep -q 'Pagina 4' "$tmp/four.xml"
[ "$(grep -o 'w:type="page"' "$tmp/four.xml" | wc -l)" -eq 3 ]
echo 'Legacy and planned PDF-to-Word export smoke tests passed'
