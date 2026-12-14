#!/usr/bin/env python3
"""Static voice-call regression checks. No credentials or network needed."""
import pathlib,re,subprocess,tempfile
root=pathlib.Path(__file__).resolve().parents[1]
page=(root/"index.php").read_text()
session=(root/"realtime-session.php").read_text()
memory=(root/"voice-memory.php").read_text()
scripts=re.findall(r"<script(?:\s[^>]*)?>(.*?)</script>",page,re.S|re.I)
assert scripts, "Missing client script"
for js in scripts:
    js=re.sub(r"<\?=.+?\?>",'"TEST"',js,flags=re.S)
    with tempfile.NamedTemporaryFile(suffix=".js",mode="w",encoding="utf8") as f:
        f.write(js);f.flush()
        subprocess.run(["node","--check",f.name],check=True)
checks={
 "no VAD response interruption": "'interrupt_response'=>false" in session,
 "balanced speech pause tolerance": "'silence_duration_ms'=>1200" in session,
 "microphone echo/noise control": all(k in page for k in ("echoCancellation:true","noiseSuppression:true","autoGainControl:true")),
 "audio recovery": all(k in page for k in ("restartIce()","voiceResumeAudio()","visibilitychange")),
 "queued tool response lifecycle": all(k in page for k in ("voiceQueueToolResult","voiceSendNextResponse","voiceToolReplies","voiceUserSpeaking")),
 "privacy scoped diagnostics": "iqia_voice_diagnostics" in memory and "company_id,user_id,session_id,event" in memory and "voiceDiagnostic(" in page,
 "mobile audio health monitor": all(k in page for k in ("voiceHealthTimer","voiceLastEventAt","voiceResumeAudio()")),
 "voice response lifecycle": all(k in page for k in ("response.created","response.done","output_audio_buffer.started","output_audio_buffer.stopped")),
 "no audio announcement collision": "voiceResponseBusy||voiceSpeaking||voiceUserSpeaking||voiceToolReplies.length" in page,
 "PDF completion voice notification": "voiceNotifyJobDone(voiceJobId)" in page,
 "PDF progress watcher": "watchPdf(voiceLiveBubble,data.pdf_job" in page,
 "memory scoped to user": "company_id=? AND user_id=?" in memory,
 "personalization memory": "quiero que (?:me hables|te comportes" in memory,
 "voice uses persistent learning engine": "iqia_learning_relevant($db,$cid,$uid,$query" in (root/"voice-memory.php").read_text(),
 "realtime context uses shared learning": "iqia_learning_relevant($db,$cid,$uid,'',6,false)" in session,
 "generic debt recall": "$debtIntent" in (root/"voice-memory.php").read_text(),
 "transcript persistence": "voiceSave('user'" in page and "voiceSave('assistant'" in page,
 "voice session cleanup": "voicePendingAnnouncements=[]" in page and "voiceStream?.getTracks()" in page,
}
for name,ok in checks.items():
 print(("PASS" if ok else "FAIL")+" "+name)
assert all(checks.values()),"Voice regression checks failed"
print("PASS JavaScript syntax and voice integration invariants")
