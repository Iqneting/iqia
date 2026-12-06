"""Real UI -> HTTP -> MariaDB -> independent scheduler -> reopened UI.
Local fixture only; runs last in CI and resets isolated local iqia_test.
"""
import json, os, pathlib, re, shutil, subprocess, tempfile, threading, time, urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from playwright.sync_api import sync_playwright

ROOT=pathlib.Path(__file__).resolve().parents[1]
assert os.environ.get("IQIA_TEST_DSN")=="mysql:host=127.0.0.1;port=3306;dbname=iqia_test;charset=utf8mb4"
assert os.environ.get("IQIA_TEST_USER")=="iqia_test"
counts={"route":0,"search":0,"assess":0,"answer":0}
quota=False
scenario='research'
class Mock(BaseHTTPRequestHandler):
    def do_POST(self):
        p=json.loads(self.rfile.read(int(self.headers["Content-Length"])))
        name=p.get("text",{}).get("format",{}).get("name","")
        annotations=[]
        if quota:
            counts["route"]+=1
            self.send_response(429);self.send_header("Content-Type","application/json");self.end_headers()
            self.wfile.write(b'{"error":{"code":"insufficient_quota"}}');return
        if name=="research_intent":
            counts["route"]+=1
            decision={"external":True,"subject":"Mercado público de software en México","clarify":False,"mode":"research","review":True,"artifact":"none","document_request":"","source_message_id":0,"reuse_source":False,"pages":3,"landscape":False,"visual":False,"image_requested":False,"real_images_requested":False,"highlight":False,"task_objective":"","remember":False,"recall_query":"mercado público","interaction":"neutral","initiative":False}
            if scenario=="pdf":
                inp=json.loads(p["input"])
                src=next(m for m in inp["recent_newest_first"] if m["role"]=="assistant" and "Resultado integral" in m["content"])
                decision.update(external=False,subject="",mode="edit",review=False,artifact="pdf",document_request="Informe anterior con resaltado amarillo",source_message_id=src["id"],reuse_source=True,pages=2,highlight=True)
            elif scenario=="conversation":
                decision.update(external=False,subject="",mode="quick",review=False,context_scope="self_contained",reasoning_effort="low")
            elif scenario=="lookup":
                decision.update(external=True,subject="Horarios de barberías de Veracruz",mode="quick",review=False,execution_profile="lookup",context_scope="self_contained",reasoning_effort="low")
            body=json.dumps(decision)
        elif name=="straipy_pdf_plan":
            page={"heading":"Resultado de aceptación","summary":"Datos recuperados del informe anterior.","cards":[{"heading":"Hallazgo","body":"Evidencia conservada."},{"heading":"Decisión","body":"Validar antes de invertir."}],"takeaway":"Siguiente paso: validar.","references":[1]}
            body=json.dumps({"title":"Informe de aceptación","pages":[page,page]})
        elif p.get("tools"):
            counts["search"]+=1
            if counts["search"]==1:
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
        elif scenario=="conversation": body="Respuesta directa de aceptación."
        else: body="[]"
        data=json.dumps({"status":"completed","id":"resp_fixture","usage":{"input_tokens":1000,"input_tokens_details":{"cached_tokens":400},"output_tokens":100,"output_tokens_details":{"reasoning_tokens":20}},"output":([{"type":"web_search_call"}] if p.get("tools") else [])+[{"type":"message","content":[{"type":"output_text","text":body,"annotations":annotations}]}]}).encode()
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
    for filename,endpoint in [("response-engine.php","responses"),("semantic-memory.php","embeddings")]:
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
    (base/"iqia-ai-company-1.json").write_text(json.dumps({"openai_api_key":"fixture-only","openai_model":"fixture","openai_reasoning_effort":"medium"}))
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
            page.locator("#message").wait_for()
            page.route("**/pdf-jobs-api.php?*",lambda route: route.abort() if route.request.method=="POST" else route.continue_())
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
            page.goto(url+"/")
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
            page.goto(url+"/")
            page.locator("#message").fill("Investiga un segundo mercado público.")
            page.locator("#message").press("Enter")
            page.get_by_text("insufficient_quota",exact=False).wait_for(timeout=20000)
            check(counts["route"]==2,"quota denial reached provider once")
            page.locator("#message").fill("Investiga un tercer mercado público.")
            page.locator("#message").press("Enter")
            page.get_by_text("Cuota del proveedor pausada",exact=False).wait_for(timeout=20000)
            check(counts["route"]==2,"quota latch prevents any second paid attempt")
            page.goto(url+"/settings.php")
            page.locator("input[name=resume_quota]").check()
            page.get_by_role("button",name="Guardar control de consumo").click()
            page.get_by_text("Control guardado.",exact=True).wait_for(timeout=15000)
            check(page.locator("input[name=resume_quota]").count()==0,"owner can resume without replacing API key")
            quota=False
            # Contextual artifact execution; no PDF command in the final user message.
            scenario="pdf"
            page.goto(url+"/")
            page.route("**/pdf-jobs-api.php?*",lambda route: route.abort() if route.request.method=="POST" else route.continue_())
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
            page.goto(url+"/")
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
            page.goto(url+"/")
            page.get_by_text("Consulta directa: horario publicado de la barbería de prueba.",exact=False).wait_for(timeout=20000)
            j=context.request.get(url+f"/pdf-jobs-api.php?id={lookupjob}").json()["job"]
            check(j["status"]=="completed" and j["execution_profile"]=="lookup","durable lookup recovered as direct answer")
            check(page.locator(".research-card").filter(has_text="¿Dónde me puedo cortar").count()==0,"lookup not rendered as research report")
            page.goto(url+"/settings.php")
            check(raw_request["request_key"][:10] in page.locator("main").inner_text(),"request usage visible across browser and worker")
            # A completed request can be replayed without model calls, preserving its source and job.
            csrf=page.locator("input[name=csrf]").first.input_value()
            before=counts.copy()
            replay=context.request.post(url+"/chat.php",headers={"X-CSRF-Token":csrf},data={**raw_request,"stream":False})
            check(replay.ok and replay.json()["pdf_job"]["status"]=="completed" and counts==before,"request replay does not pay for completed lookup again")
            scenario="conversation";page.goto(url+"/")
            page.locator("#message").fill("Dame una respuesta de aceptación.")
            with page.expect_response(lambda r:"/chat.php" in r.url and r.request.method=="POST",timeout=20000) as submission:
                page.locator("#message").press("Enter")
            raw=submission.value.request.post_data_json
            events=[json.loads(line) for line in submission.value.text().splitlines() if line.strip()]
            check(any(x.get("type")=="done" for x in events),"normal streaming chat persists receipt")
            before=counts.copy()
            replay=context.request.post(url+"/chat.php",headers={"X-CSRF-Token":csrf},data={**raw,"stream":False})
            check(replay.ok and replay.json()["answer"]=="Respuesta directa de aceptación." and counts==before,"direct chat replay no coordinator or duplicate reply")
            anon=browser.new_context()
            check(anon.request.get(url+f"/pdf-jobs-api.php?id={jid}").status==401,"anonymous access denied")
            anon.close();context.close();browser.close()
    except Exception:
        log.flush();log.seek(0);print(log.read()[-12000:]);raise
    finally:
        server.terminate();server.wait(timeout=10);log.close();mock.shutdown();mock.server_close()
