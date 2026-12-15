"""Real UI -> HTTP -> MariaDB -> independent scheduler -> reopened UI.
Local fixture only; runs last in CI and resets isolated local iqia_test.
"""
import base64, json, os, pathlib, re, shutil, subprocess, tempfile, threading, time, urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from playwright.sync_api import sync_playwright

from collections import defaultdict
from tiktoken import get_encoding

ROOT=pathlib.Path(os.environ.get("IQIA_FIXTURE_ROOT", pathlib.Path(__file__).resolve().parents[1]))
REAL_MODELS=os.environ.get('IQIA_MODEL_FIXTURE')=='1'
PREVIOUS=os.environ.get('IQIA_FIXTURE_BASELINE')=='039'
CANDIDATE=not os.environ.get('IQIA_FIXTURE_BASELINE')
MODEL_USAGE=defaultdict(lambda: defaultdict(lambda: dict(calls=0,input_tokens=0,output_tokens=0)))
encoder=get_encoding("o200k_base")
usage=defaultdict(lambda: dict(calls=0,input_tokens=0,output_tokens=0,errors=0))
def token_count(value):
    text=value if isinstance(value,str) else json.dumps(value,ensure_ascii=False,separators=(",",":"))
    return len(encoder.encode_ordinary(text))
assert os.environ.get("IQIA_TEST_DSN")=="mysql:host=127.0.0.1;port=3306;dbname=iqia_test;charset=utf8mb4"
assert os.environ.get("IQIA_TEST_USER")=="iqia_test"
counts={"route":0,"search":0,"assess":0,"answer":0}
quota=False
scenario='research'
file_counts={"extract":0,"reply":0,"original":0}
class Mock(BaseHTTPRequestHandler):
    def do_POST(self):
        p=json.loads(self.rfile.read(int(self.headers["Content-Length"])))
        wire=p.copy()
        if isinstance(p.get("input"),list) and p["input"] and p["input"][0].get("role")=="developer":
            items=list(p["input"]);prefix=[]
            while items and items[0].get("role")=="developer": prefix.append(items.pop(0)["content"])
            p={**p,"instructions":"".join(prefix),"input":items}
            name=p.get("text",{}).get("format",{}).get("name","")
            if name=="research_intent": p["input"]=items[0]["content"]
        elif not os.environ.get("IQIA_FIXTURE_BASELINE") and self.path.endswith("/responses"):
            raise AssertionError("Developer prefix must precede dynamic payload")
        name=p.get("text",{}).get("format",{}).get("name","")
        sample=usage[scenario]
        sample["calls"]+=1
        if self.path.endswith("/responses"):
            if REAL_MODELS:
                assert p["model"] in ("gpt-6.2-astra","gpt-6.2-sol","gpt-6-luna"),(name,p["model"])
                if name=="research_intent": assert p["model"]==("gpt-6.2-sol" if PREVIOUS else "gpt-6-luna")
                if name=="learning_facts": assert p["model"]=="gpt-6-luna"
                if name=="straipy_pdf_plan": assert p["model"]==("gpt-6.2-astra" if PREVIOUS else "gpt-6.2-sol")
                if not name and not p.get("tools") and scenario in ("expense_list","intent_repair","followup"):
                    assert p["model"]==("gpt-6.2-astra" if PREVIOUS else "gpt-6.2-sol"),(scenario,p["model"])
            else:
                expected="fixture-utility" if name in ("research_intent","research_assessment","learning_facts") else "fixture"
                assert p["model"]==expected,(name,p["model"])
        annotations=[]
        if quota:
            counts["route"]+=1
            sample["errors"]+=1
            self.send_response(429);self.send_header("Content-Type","application/json");self.end_headers()
            self.wfile.write(b'{"error":{"code":"insufficient_quota"}}');return
        if p.get("instructions","").startswith("Analiza el archivo como fuente privada"):
            file_counts["extract"]+=1
            part=p["input"][0]["content"][1]
            if part["type"]=="input_image":
                assert part["image_url"].startswith("data:image/png;base64,")
                assert base64.b64decode(part["image_url"].split(",",1)[1]).startswith(b"\x89PNG")
                body="Captura: se observa un indicador de prueba."
            else:
                assert part["type"]=="input_file"
                assert base64.b64decode(part["file_data"].split(",",1)[1]).startswith(b"%PDF-")
                body="Informe: importe de prueba 15,080 MXN. Página 1."
        elif name=="research_intent":
            if not os.environ.get("IQIA_FIXTURE_BASELINE"):
                assert len(p["instructions"])<4600,"compact semantic policy"
                inp=json.loads(p["input"])
                assert all(len(m["content"].encode())<= (1100 if i<4 else 160) for i,m in enumerate(inp["recent_newest_first"])),"bounded routing preview"
            counts["route"]+=1
            decision={"external":True,"subject":"Mercado público de software en México","clarify":False,"mode":"research","review":True,"artifact":"none","document_request":"","source_message_id":0,"reuse_source":False,"pages":3,"landscape":False,"visual":False,"image_requested":False,"real_images_requested":False,"highlight":False,"task_objective":"","remember":False,"recall_query":"mercado público","interaction":"neutral","initiative":False,"execution_profile":"deep"}
            if scenario=="pdf":
                inp=json.loads(p["input"])
                src=next(m for m in inp["recent_newest_first"] if m["role"]=="assistant" and "Resultado integral" in m["content"])
                decision.update(external=False,subject="",mode="edit",review=False,artifact="pdf",document_request="Informe anterior con resaltado amarillo",source_message_id=src["id"],reuse_source=True,pages=2,highlight=True)
            elif scenario=="conversation":
                decision.update(external=False,subject="",mode="quick",review=False,context_scope="self_contained",reasoning_effort="low")
                if CANDIDATE: decision["direct_answer"]="Respuesta directa de aceptación."
            elif scenario=="followup":
                inp=json.loads(p["input"])
                src=next(m for m in inp["recent_newest_first"] if m["role"]=="assistant" and "Consulta directa:" in m["content"])
                decision.update(external=True,subject="Horarios de barberías de Veracruz",mode="quick",review=False,execution_profile="lookup",context_scope="recent",reasoning_effort="low",existing_source_ids=[src["id"]],existing_evidence_sufficient=True)
            elif scenario=="stop":
                inp=json.loads(p["input"])
                target=next(j["target"] for j in inp["active_jobs"] if j["target"].startswith("pdf:"))
                decision.update(external=False,subject="",mode="quick",review=False,execution_profile="standard",cancel_targets=[target],delivery="cancel_only")
            elif scenario=="delegation":
                decision.update(external=False,subject="",mode="reasoning",review=False,execution_profile="standard",delivery="background",background_authority="current_user",task_objective="Preparar análisis de gastos en segundo plano")
            elif scenario=="intent_repair":
                inp=json.loads(p["input"])
                target=next(j["target"] for j in inp["active_jobs"] if j["target"].startswith("task:") and "análisis de gastos" in j["objective"])
                decision.update(external=False,subject="",mode="reasoning",review=False,execution_profile="standard",context_scope="recent",reasoning_effort="low",delivery="conversation",background_authority="none",task_objective="Preparar listado",cancel_targets=[target])
            elif scenario=="expense_list":
                decision.update(external=False,subject="",mode="reasoning",review=False,execution_profile="standard",context_scope="recent",reasoning_effort="low",delivery="conversation",background_authority="none",task_objective="Preparar listado cronológico")
            elif scenario=="lookup":
                decision.update(external=True,subject="Horarios de barberías de Veracruz",mode="quick",review=False,execution_profile="lookup",context_scope="self_contained",reasoning_effort="low")
            elif scenario in ("attachments","attachment_recall"):
                inp=json.loads(p["input"])
                sources=inp["private_sources"]
                if scenario=="attachments":
                    assert len([r for r in sources if r.get("current")])==2
                names={r["filename"]:r["id"] for r in sources}
                assert "captura.png" in names and "informe.pdf" in names
                selected=[names["captura.png"],names["informe.pdf"]]
                decision.update(external=False,subject="",mode="edit",review=False,attachment_ids=selected,attachment_reread_ids=selected if scenario=="attachments" else [])
            body=json.dumps(decision)
        elif name=="straipy_pdf_plan":
            page={"heading":"Resultado de aceptación","summary":"Datos recuperados del informe anterior.","cards":[{"heading":"Hallazgo","body":"Evidencia conservada."},{"heading":"Decisión","body":"Validar antes de invertir."}],"takeaway":"Siguiente paso: validar.","references":[1]}
            body=json.dumps({"title":"Informe de aceptación","pages":[page,page]})
        elif scenario in ("attachments","attachment_recall") and not p.get("tools"):
            file_counts["reply"]+=1
            content=json.dumps(p["input"],ensure_ascii=False)
            assert "15,080 MXN" in content and "indicador de prueba" in content
            raw=[part for msg in p["input"] if isinstance(msg.get("content"),list) for part in msg["content"] if part.get("type") in ("input_image","input_file")]
            if scenario=="attachments":
                assert len(raw)==2
                file_counts["original"]+=1
            else: assert not raw
            body="Fuentes recuperadas: captura.png e informe.pdf. Total 15,080 MXN."
        elif p.get("tools"):
            counts["search"]+=1
            if counts["search"]==1:
                sample["errors"]+=1
                self.send_response(503);self.send_header("Content-Type","application/json");self.end_headers()
                self.wfile.write(b'{"error":{"code":"server_error"}}');return
            if scenario=="lookup":
                assert p["reasoning"]["effort"]=="low" and p["tools"][0]["search_context_size"]=="low"
                assert len(p["input"])==1 and p["input"][0]["content"]=="Horarios de barberías de Veracruz"
                body="Consulta directa: horario publicado de la barbería de prueba."
            else: body="Hallazgo ficticio de aceptación."
            annotations=[{"type":"url_citation","title":"Fuente de aceptación","url":"https://example.org/acceptance"}]
        elif name=="research_assessment":
            counts["assess"]+=1
            body=json.dumps({"decision":"finish","next_subject":"","limitations":""})
        elif "Sintetiza los hallazgos" in json.dumps(p,ensure_ascii=False):
            counts["answer"]+=1;body="Resultado integral de aceptación."
        elif scenario=="followup": body="Recuperé la información ya guardada, sin buscar de nuevo."
        elif scenario in ("expense_list","intent_repair"):
            assert "Entrega el resultado solicitado directamente" in p["instructions"]
            body="1 de diciembre: boleto de prueba. 2 de diciembre: hospedaje de prueba. Total de prueba: 15080 MXN."
        elif scenario=="conversation": body="Respuesta directa de aceptación."
        else: body="[]"
        measured_input=token_count(wire)
        measured_output=token_count(body)
        sample["input_tokens"]+=measured_input
        sample["output_tokens"]+=measured_output
        bucket=MODEL_USAGE[scenario][p['model']];bucket['calls']+=1;bucket['input_tokens']+=measured_input;bucket['output_tokens']+=measured_output
        data=json.dumps({"status":"completed","id":"resp_fixture","usage":{"input_tokens":measured_input,"input_tokens_details":{"cached_tokens":0},"output_tokens":measured_output,"output_tokens_details":{"reasoning_tokens":0}},"output":([{"type":"web_search_call"}] if p.get("tools") else [])+[{"type":"message","content":[{"type":"output_text","text":body,"annotations":annotations}]}]}).encode()
        if p.get("stream"):
            self.send_response(200);self.send_header("Content-Type","text/event-stream");self.end_headers()
            for event in [{"type":"response.output_text.delta","delta":body},{"type":"response.completed","response":json.loads(data)}]:
                self.wfile.write(("data: "+json.dumps(event)+"\n\n").encode())
            self.wfile.flush()
        else:
            self.send_response(200);self.send_header("Content-Type","application/json");self.end_headers();self.wfile.write(data)
    def log_message(self,*args): pass
def check(ok,label):
    if not ok: raise AssertionError(label)
    print("OK",label,flush=True)
with tempfile.TemporaryDirectory(prefix="straipy-e2e-") as tmp:
    base=pathlib.Path(tmp);site=base/"public_html"
    shutil.copytree(ROOT,site,ignore=shutil.ignore_patterns(".git","node_modules","__pycache__"))
    mock=ThreadingHTTPServer(("127.0.0.1",0),Mock)
    threading.Thread(target=mock.serve_forever,daemon=True).start()
    for filename,endpoint in [("response-engine.php","responses"),("semantic-memory.php","embeddings"),("pdf-visual.php","images/generations"),("settings.php","models/gpt-6.2-astra")]:
        f=site/filename;raw=f.read_text();old="https://api.openai.com/v1/"+endpoint
        assert old in raw
        f.write_text(raw.replace(old,f"http://127.0.0.1:{mock.server_port}/v1/{endpoint}"))
    (base/"iqia-config.php").write_text("<?php return ['host'=>'127.0.0.1','port'=>3306,'database'=>'iqia_test','username'=>'iqia_test','password'=>'iqia_test','setup_key'=>'fixture-only-012345678901234567890123456789'];")
    reset=base/"reset.php"
    reset.write_text("""<?php
$db=new PDO(getenv('IQIA_TEST_DSN'),getenv('IQIA_TEST_USER'),getenv('IQIA_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')exit(2);
$db->exec('SET FOREIGN_KEY_CHECKS=0');
foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $n){
 if(!preg_match('/^iqia_[a-z_]+$/D',$n))exit(3);
 $db->exec('DROP TABLE '.$n);
}
$db->exec('SET FOREIGN_KEY_CHECKS=1');
""")
    subprocess.run(["php",str(reset)],check=True)
    fixture_config={"openai_api_key":"fixture-only","openai_model":"gpt-6.2-astra" if REAL_MODELS else "fixture","openai_reasoning_effort":"medium"}
    if not REAL_MODELS: fixture_config["openai_utility_model"]="fixture-utility"
    (base/"iqia-ai-company-1.json").write_text(json.dumps(fixture_config))
    url="http://localhost:18769";log=(base/"http.log").open("w+")
    server=subprocess.Popen(["php","-S","127.0.0.1:18769","-t",str(site)],stdout=log,stderr=log)
    try:
        for _ in range(100):
            try: urllib.request.urlopen(url+"/release.json",timeout=1).close();break
            except Exception: time.sleep(.1)
        else: raise RuntimeError("PHP did not start")
        with sync_playwright() as p:
            browser=p.chromium.launch()
            context=browser.new_context(viewport={"width":390,"height":844},is_mobile=True,has_touch=True)
            page=context.new_page();errors=[];page.on("pageerror",lambda e:errors.append(str(e)))
            page.goto(url+"/setup.php")
            page.get_by_role("button",name="Instalar tablas").click()
            page.get_by_text("Esquema inicial instalado",exact=False).wait_for(timeout=15000)
            page.goto(url+"/login.php")
            page.locator("#key").fill("fixture-only-012345678901234567890123456789")
            page.locator("#email").fill("qa@example.org")
            page.locator("#pw").fill("Fixture-only-password")
            page.locator("button[type=submit]").click()
            workspace_url=url+("/?workspace=1" if (site/"saas-admin.php").exists() else "/")
            if (site/"saas-admin.php").exists():
                page.get_by_role("heading",name="Administración SaaS").wait_for()
                check(page.url.endswith("/saas-admin.php"),"master first login lands on dashboard")
                page.goto(url+"/")
                check(page.url.endswith("/saas-admin.php"),"master root lands on dashboard")
                page.goto(url+"/login.php")
                check(page.url.endswith("/saas-admin.php"),"authenticated master login lands on dashboard")
                page.get_by_role("link",name="Asistente de prueba").click()
            page.locator("#message").wait_for()
            if (site/"saas-admin.php").exists():
                demo=browser.new_context()
                d=demo.new_page()
                d.goto(url+"/register.php")
                d.locator("#company").fill("Demo aislada")
                d.locator("#email").fill("demo@example.org")
                d.locator("#password").fill("Fixture-demo-password")
                d.get_by_role("button",name="Crear mi espacio").click()
                d.locator("#message").wait_for()
                check(d.url.rstrip("/")==url,"customer registration lands directly in workspace")
                check(demo.request.get(url+"/chat.php").json()["messages"]==[],"new tenant starts empty")
                check(demo.request.get(url+"/saas-admin.php").status==403,"tenant cannot access master administration")
                check(demo.request.get(url+"/settings.php").status==403,"tenant cannot change central key or limits")
                page.goto(url+"/saas-admin.php")
                row=page.locator("article").filter(has_text="Demo aislada")
                row.locator("select[name=enabled]").select_option("0")
                row.get_by_role("button",name="Guardar acceso").click()
                check(demo.request.get(url+"/chat.php").status==401,"suspension revokes existing session")
                row=page.locator("article").filter(has_text="Demo aislada")
                row.locator("select[name=enabled]").select_option("1")
                row.locator("input[name=expires_on]").fill("2020-01-01")
                row.get_by_role("button",name="Guardar acceso").click()
                d.goto(url+"/login.php")
                d.locator("#email").fill("demo@example.org")
                d.locator("#pw").fill("Fixture-demo-password")
                d.locator("button[type=submit]").click()
                check("prueba vencida" in d.locator("main").inner_text(),"expired demo cannot login")
                row=page.locator("article").filter(has_text="Demo aislada")
                row.locator("input[name=expires_on]").fill("")
                row.get_by_role("button",name="Guardar acceso").click()
                d.goto(url+"/login.php")
                d.locator("#email").fill("demo@example.org")
                d.locator("#pw").fill("Fixture-demo-password")
                d.locator("button[type=submit]").click()
                d.locator("#message").wait_for()
                check(demo.request.get(url+"/chat.php").json()["messages"]==[],"reactivation preserves isolated workspace")
                demo.close()
                page.goto(workspace_url)
            page.route("**/pdf-jobs-api.php?*",lambda route: route.abort() if route.request.method=="POST" else route.continue_())
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("Investiga el mercado público de software en México con fuentes.")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=20000) as submission:
                page.locator("#message").press("Enter")
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            done=next(x for x in events if x.get("type")=="done");jid=done["pdf_job"]["id"]
            page.get_by_text("Solicitud registrada",exact=True).wait_for()
            state=context.storage_state()
            check(not errors,"UI registers durable job without JS exception")
            context.close();browser.close()
            check(counts["search"]==0,"browser closed before search")
            worker=subprocess.run(["php",str(site/"scheduler.php"),"--work-only"],capture_output=True,text=True,timeout=100)
            check(worker.returncode==0,"independent scheduler: "+worker.stderr[-500:])
            check(counts=={"route":1,"search":2,"assess":1,"answer":1},f"bounded retry and synthesis {counts}")
            browser=p.chromium.launch()
            context=browser.new_context(storage_state=state,viewport={"width":390,"height":844},is_mobile=True,has_touch=True)
            page=context.new_page();page.on("pageerror",lambda e:errors.append(str(e)))
            page.goto(workspace_url)
            card=page.locator(".research-card").last
            card.wait_for(timeout=20000);card.click()
            page.get_by_text("Resultado integral de aceptación.",exact=False).wait_for(timeout=10000)
            page.reload();card.wait_for(timeout=20000)
            job=context.request.get(url+f"/pdf-jobs-api.php?id={jid}").json()["job"]
            check(job["status"]=="completed" and job["sources_count"]==1,"same result and citation restored after reload")
            check(not errors,"reopened UI without JS error")
            check(counts["search"]==2,"reload does not duplicate search")
            # Fresh small batches wait instead of paying for each turn.
            before=counts.copy()
            m=subprocess.run(["php",str(site/"scheduler.php"),"--maintenance-only"],capture_output=True,text=True,timeout=30)
            check(m.returncode==0 and counts==before,"fresh small learning batch does not spend")
            page.goto(url+"/settings.php")
            check("5 / sin tope" in page.locator("main").inner_text(),"ledger counts route, failed attempt, search, assessment, synthesis")
            quota=True
            page.goto(workspace_url)
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("Investiga un segundo mercado público.")
            page.locator("#message").press("Enter")
            page.get_by_text("insufficient_quota",exact=False).wait_for(timeout=20000)
            check(counts["route"]==2,"quota denial reached provider once")
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("Investiga un tercer mercado público.")
            page.locator("#message").press("Enter")
            page.get_by_text("Cuota del proveedor pausada",exact=False).wait_for(timeout=20000)
            check(counts["route"]==2,"quota latch prevents any second paid attempt")
            page.goto(url+"/settings.php")
            page.locator("input[name=resume_quota]").scroll_into_view_if_needed()
            page.locator("input[name=resume_quota]").check()
            page.get_by_role("button",name="Guardar control de consumo").click()
            page.get_by_text("Control guardado.",exact=True).wait_for(timeout=15000)
            check(page.locator("input[name=resume_quota]").count()==0,"owner can resume without replacing API key")
            quota=False
            # Contextual artifact execution; no PDF command in the final user message.
            scenario="pdf"
            page.goto(workspace_url)
            page.route("**/pdf-jobs-api.php?*",lambda route: route.abort() if route.request.method=="POST" else route.continue_())
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("Déjamelo listo para llevar, en dos hojas y con lo importante marcado.")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=20000) as submission:
                page.locator("#message").press("Enter")
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            docjob=next(x for x in events if x.get("type")=="done")["pdf_job"]["id"]
            state=context.storage_state()
            context.close();browser.close()
            worker=subprocess.run(["php",str(site/"scheduler.php"),"--work-only"],capture_output=True,text=True,timeout=100)
            check(worker.returncode==0,"document completed independently: "+worker.stderr[-500:])
            browser=p.chromium.launch()
            context=browser.new_context(storage_state=state)
            page=context.new_page();page.on("pageerror",lambda e:errors.append(str(e)))
            page.goto(workspace_url)
            page.locator("a[href*='pdf-download.php']").last.wait_for(timeout=20000)
            j=context.request.get(url+f"/pdf-jobs-api.php?id={docjob}").json()["job"]
            check(j["status"]=="completed","contextual document persisted")
            download=context.request.get(url+"/"+j["artifact"]["url"])
            blob=download.body()
            check(download.ok and blob.startswith(b"%PDF-1.4"),"authenticated download yields valid PDF")
            check(blob.count(b"/Type /Page /Parent")==2 and b"1 0.92 0.28 rg" in blob,"actual document has 2 pages and yellow highlighting")
            check(counts["search"]==2,"existing research reused without paying for new searches")
            # Standalone local lookup uses one search execution and no paid assessment or synthesis.
            scenario="lookup"
            before=counts.copy()
            page.route("**/pdf-jobs-api.php?*",lambda route: route.abort() if route.request.method=="POST" else route.continue_())
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("¿Dónde me puedo cortar el pelo cerca del centro de Veracruz?")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=20000) as submission:
                page.locator("#message").press("Enter")
            raw_request=submission.value.request.post_data_json
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            lookupjob=next(x for x in events if x.get("type")=="done")["pdf_job"]["id"]
            state=context.storage_state();context.close();browser.close()
            worker=subprocess.run(["php",str(site/"scheduler.php"),"--work-only"],capture_output=True,text=True,timeout=100)
            check(worker.returncode==0,"lookup completed in independent worker")
            check(counts=={**before,"route":before["route"]+1,"search":before["search"]+1},"one coordinator plus one search; no extra assessment or synthesis")
            browser=p.chromium.launch();context=browser.new_context(storage_state=state);page=context.new_page()
            page.goto(workspace_url)
            page.get_by_text("Consulta directa: horario publicado de la barbería de prueba.",exact=False).wait_for(timeout=20000)
            j=context.request.get(url+f"/pdf-jobs-api.php?id={lookupjob}").json()["job"]
            check(j["status"]=="completed" and j["execution_profile"]=="lookup","durable lookup recovered as direct answer")
            check(page.locator(".research-card").filter(has_text="¿Dónde me puedo cortar").count()==0,"lookup not rendered as research report")
            page.goto(url+"/settings.php")
            page.get_by_text("Consumo por solicitud · últimos 7 días",exact=True).click()
            check(raw_request["request_key"][:10] in page.locator("main").inner_text(),"request usage visible across browser and worker")
            # A completed request can be replayed without model calls, preserving its source and job.
            csrf=page.locator("input[name=csrf]").first.input_value()
            before=counts.copy()
            replay=context.request.post(url+"/chat.php",headers={"X-CSRF-Token":csrf},data={**raw_request,"stream":False})
            check(replay.ok and replay.json()["pdf_job"]["status"]=="completed" and counts==before,"request replay does not pay for completed lookup again")
            scenario="conversation";page.goto(workspace_url)
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.evaluate("""() => { window.progressSnapshots=[]; const e=document.getElementById('thinking'); new MutationObserver(()=>{if(!e.hidden){const c=getComputedStyle(e);window.progressSnapshots.push({inThread:e.parentElement.id==='thread',position:c.position,backdrop:c.backdropFilter,height:e.getBoundingClientRect().height});}}).observe(e,{attributes:true,attributeFilter:['hidden']}); }""")
            page.locator("#message").fill("Dame una respuesta de aceptación.")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=20000) as submission:
                page.locator("#message").press("Enter")
            raw=submission.value.request.post_data_json
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            check(any(x.get("type")=="done" for x in events),"normal streaming chat persists receipt")
            page.locator("button.send:not([disabled])").wait_for(timeout=10000)
            snapshots=page.evaluate("window.progressSnapshots")
            check(bool(snapshots) and all(v["inThread"] and v["position"]!="fixed" and v["backdrop"]=="none" and v["height"]<90 for v in snapshots),"compact progress appears inside chat without blocking overlay")
            check(page.locator("#thinking:visible").count()==0,"progress clears when real response completes")
            before=counts.copy()
            replay=context.request.post(url+"/chat.php",headers={"X-CSRF-Token":csrf},data={**raw,"stream":False})
            check(replay.ok and replay.json()["answer"]=="Respuesta directa de aceptación." and counts==before,"direct chat replay no coordinator or duplicate reply")
            check(usage["conversation"]["calls"]==(1 if CANDIDATE else 2),"social turn uses one generated call only on candidate")
            # Private multimodal upload and persistent semantic recall after a fresh browser session.
            scenario="attachments"
            png=base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jV1sAAAAASUVORK5CYII=")
            pdfbytes=pathlib.Path("/tmp/straipy-test.pdf").read_bytes()
            page.locator("#attachment-input").set_input_files([{"name":"captura.png","mimeType":"image/png","buffer":png},{"name":"informe.pdf","mimeType":"application/pdf","buffer":pdfbytes}])
            check(page.locator("#attachments .attachment-chip").count()==2,"two attachment chips visible")
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("¿Qué datos hay en ambos archivos?")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=30000) as submission:
                page.locator("#message").press("Enter")
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            check(any(x.get("type")=="done" for x in events),"multimodal chat completed")
            page.get_by_text("Fuentes recuperadas: captura.png e informe.pdf. Total 15,080 MXN.",exact=False).first.wait_for(timeout=10000)
            check(file_counts=={"extract":2,"reply":1,"original":1},"native image and PDF parts, private source selection")
            history=context.request.get(url+"/chat.php").json()["messages"]
            owned=next(m["attachments"] for m in reversed(history) if m.get("attachments"))
            check(len(owned)==2,"attachments durably associated to original user turn")
            byname={r["filename"]:r["id"] for r in owned}
            check(context.request.get(url+"/attachment-download.php?id="+byname["captura.png"]).body()==png,"authenticated original download byte equality")
            state=context.storage_state()
            context.close();browser.close()
            browser=p.chromium.launch()
            context=browser.new_context(storage_state=state)
            page=context.new_page();page.on("pageerror",lambda e:errors.append(str(e)))
            page.goto(workspace_url)
            page.locator("a[href*='attachment-download.php']").first.wait_for(timeout=20000)
            scenario="attachment_recall"
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("¿Y cuál era el importe de lo que te envié?")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=30000) as submission:
                page.locator("#message").press("Enter")
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            check(any(x.get("type")=="done" for x in events),"contextual recall after browser closed")
            check(file_counts=={"extract":2,"reply":2,"original":1},"cached analysis reused; no repeated multimodal read")
            check(counts["search"]==3,"private sources never trigger public search in acceptance case")
            # Reuse known evidence and cancel both by button and natural language.
            scenario="followup";before=counts.copy()
            page.locator("#message").fill("Dame las ubicaciones que ya encontraste")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=30000) as submission:
                page.locator("#message").press("Enter")
            check("Recuperé la información" in submission.value.text() and counts["search"]==before["search"],"follow-up reuses prior result without new search")
            page.route("**/pdf-jobs-api.php?*",lambda route: route.abort() if route.request.method=="POST" and (route.request.post_data_json or {}).get("action")!="cancel" else route.continue_())
            for by_text in [False,True]:
                scenario="research";page.locator("button.send:not([disabled])").wait_for(timeout=20000)
                page.locator("#message").fill("Investiga a fondo el mercado de prueba "+str(by_text))
                with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=30000) as submission:
                    page.locator("#message").press("Enter")
                events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
                stopid=next(x for x in events if x.get("type")=="done")["pdf_job"]["id"]
                before=counts.copy()
                if by_text:
                    scenario="stop";page.locator("button.send:not([disabled])").wait_for(timeout=20000);page.locator("#message").fill("Ya no continúes con esa investigación")
                    with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=30000) as submission:
                        page.locator("#message").press("Enter")
                    check("cancelled_work" in submission.value.text(),"semantic cancellation acknowledged")
                else:
                    page.get_by_role("button",name="Detener trabajo").last.click()
                page.get_by_text("Trabajo detenido",exact=True).last.wait_for(timeout=10000)
                job=context.request.get(url+f"/pdf-jobs-api.php?id={stopid}").json()["job"]
                check(job["status"]=="cancelled" and counts["search"]==before["search"],"stop persisted without paid search")
            # Real DOM presentation, mobile overflow and injection resistance.
            if not os.environ.get("IQIA_FIXTURE_BASELINE"):
                check(page.evaluate("""() => {const e=document.createElement('div');renderAnswer(e,'## Gastos\\n\\n| Fecha | Concepto | Importe |\\n| --- | --- | ---: |\\n| 2 dic. | Hotel | $1,100.00 |\\n| **Total** | | **$1,100.00** |\\n\\n- Aclaración\\n\\n<img src=x onerror=alert(1)>');return e.querySelectorAll('table tbody tr').length===2&&e.querySelector('th').textContent==='Fecha'&&e.querySelector('td strong').textContent==='Total'&&e.querySelector('li').textContent==='Aclaración'&&!e.querySelector('img')&&e.textContent.includes('<img');}"""),"safe Markdown table and formatting render without HTML injection")
            # Actual mobile viewport, including the intrinsic width of a real response inside main.
            # These checks render locally and never send a chat request.
            if not os.environ.get("IQIA_FIXTURE_BASELINE"):
                before=counts.copy()
                mobile=browser.new_context(storage_state=context.storage_state(),viewport={"width":390,"height":844},is_mobile=True,has_touch=True)
                mp=mobile.new_page()
                mp.goto(workspace_url)
                mp.locator("#message").wait_for()
                wide="| "+" | ".join("Columna "+str(i) for i in range(8))+" |\\n| "+" | ".join(["---"]*8)+" |\\n| "+" | ".join(["Texto extenso de prueba"]*8)+" |\\n\\n"
                # use actual newlines when sending the fixture to the browser
                wide=wide.replace("\\n","\n")+"\n\x60\x60\x60text\n"+"X"*220+"\n\x60\x60\x60"
                mp.evaluate("(txt)=>{ const el=append('assistant',txt);el.id='layout-regression'; }",wide)
                for width in (320,390,430,780):
                    mp.set_viewport_size({"width":width,"height":844})
                    metrics=mp.evaluate("""() => {const root=document.documentElement, q=s=>document.querySelector(s);const table=q('#layout-regression .answer-table-scroll'),code=q('#layout-regression pre');return {viewport:innerWidth,root:root.scrollWidth,body:document.body.scrollWidth,center:q('.center').getBoundingClientRect().width,composer:q('.composer').getBoundingClientRect().right,header:q('header').scrollWidth,tableWidth:table.clientWidth,tableScroll:table.scrollWidth,codeWidth:code.clientWidth,codeScroll:code.scrollWidth};}""")
                    check(metrics["viewport"]==width and metrics["root"]<=width+1 and metrics["body"]<=width+1 and metrics["composer"]<=width+1 and metrics["header"]<=width+1 and metrics["center"]<=min(width,680)+1,"mobile width "+str(width)+" remains contained: "+str(metrics))
                    check(metrics["tableScroll"]>metrics["tableWidth"] and metrics["codeScroll"]>metrics["codeWidth"],"wide table and code scroll inside response")
                mp.set_viewport_size({"width":390,"height":844})
                mp.evaluate("(txt)=>openResearch({full:txt,title:'Prueba visual',partial:false},null)",wide)
                check(mp.evaluate("""() => {const d=document.getElementById('research-dialog'),t=d.querySelector('.answer-table-scroll');return d.open&&d.getBoundingClientRect().width<=innerWidth&&document.documentElement.scrollWidth<=innerWidth+1&&t.scrollWidth>t.clientWidth;}"""),"mobile research dialog contains wide content")
                mobile.close()
                check(counts==before,"responsive rendering does not make provider calls")
                check(page.evaluate("""() => {const e=append('assistant','Prueba de anchura');const c=document.querySelector('.center');const ok=c.getBoundingClientRect().width<=680.5&&document.documentElement.scrollWidth<=innerWidth+1;e.remove();return ok;}"""),"desktop chat retains centered reading column")
            # Delivery and depth are independent. Explicit delegation works; correction cancels and still answers.
            scenario="delegation";page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("Déjalo trabajando mientras salgo")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=30000) as submission:
                page.locator("#message").press("Enter")
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            delegated=next(x for x in events if x.get("type")=="done")
            taskid=delegated["task_id"]
            check(taskid>0,"explicit authorized delegation persists")
            for kind,phrase in [("intent_repair","No es una tarea, dame el listado por aquí"),("expense_list","Ahora quiero el listado cronológico de los gastos")]:
                scenario=kind;page.locator("button.send:not([disabled])").wait_for(timeout=20000)
                page.locator("#message").fill(phrase)
                with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=30000) as submission:
                    page.locator("#message").press("Enter")
                events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
                answer=next(x for x in events if x.get("type")=="done")
                check("1 de diciembre" in answer["answer"] and "task_id" not in answer and "pdf_job" not in answer,"chat returns requested list rather than creating task")
                if kind=="intent_repair":
                    check("task:"+str(taskid) in answer.get("cancelled_work",[]),"correction cancels previous task and still responds")
            check(context.request.get(url+f"/tasks-api.php?id={taskid}").json()["task"]["status"]=="cancelled","superseded task remains cancelled")
            scenario="delegation"
            page.locator("button.send:not([disabled])").wait_for(timeout=20000)
            page.locator("#message").fill("Prepara ese análisis en segundo plano mientras salgo")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST") as submission:
                page.locator("#message").press("Enter")
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            completed_id=next(x for x in events if x.get("type")=="done")["task_id"]
            subprocess.run(["php",str(site/"scheduler.php"),"--work-only"],check=True,timeout=100)
            completed=context.request.get(url+f"/tasks-api.php?id={completed_id}").json()["task"]
            check(completed["status"]=="completed" and completed["result"],"delegated task delivered after scheduler")
            scenario="idle_learning"
            # Age fixture messages so maintenance is due. The mock returns malformed learning output.
            # Both versions keep the cursor. Only the optimized scheduler defers the second attempt.
            subprocess.run(["php","-r","$d=new PDO(getenv('IQIA_TEST_DSN'),getenv('IQIA_TEST_USER'),getenv('IQIA_TEST_PASSWORD'));$d->exec('UPDATE iqia_messages SET created_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)');"],check=True)
            first=subprocess.run(["php",str(site/"scheduler.php"),"--maintenance-only"])
            check(first.returncode==1 and usage[scenario]["calls"]==1,"idle learning failure measured")
            second=subprocess.run(["php",str(site/"scheduler.php"),"--maintenance-only"])
            baseline=os.environ.get("IQIA_FIXTURE_BASELINE")=="1"
            check(second.returncode==int(baseline) and usage[scenario]["calls"]==(2 if baseline else 1),"idle retry behavior measured")
            anon=browser.new_context()
            check(anon.request.get(url+"/attachment-download.php?id="+byname["captura.png"]).status==401,"private attachment denied to unauthenticated visitor")
            check(anon.request.get(url+f"/pdf-jobs-api.php?id={jid}").status==401,"anonymous access denied")
            anon.close();context.close();browser.close()
    except Exception:
        log.flush();log.seek(0);print(log.read()[-12000:]);raise
    finally:
        server.terminate();server.wait(timeout=10);log.close();mock.shutdown();mock.server_close()

print("HTTP_ECONOMY "+json.dumps(dict(usage),sort_keys=True))
print("MODEL_ECONOMY "+json.dumps({scenario:dict(models) for scenario,models in MODEL_USAGE.items()},sort_keys=True))
if REAL_MODELS:
    rates={"gpt-6.2-astra":(8,40),"gpt-6.2-sol":(2,10),"gpt-6-luna":(.1,.5)}
    cost={scenario:sum((u["input_tokens"]*rates[m][0]+u["output_tokens"]*rates[m][1])/1e6 for m,u in models.items()) for scenario,models in MODEL_USAGE.items()}
    print("SIMULATED_TEXT_USD "+json.dumps(cost,sort_keys=True))
