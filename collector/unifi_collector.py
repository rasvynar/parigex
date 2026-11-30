#!/usr/bin/env python3
# Parigex UniFi collector
# Copyright (C) PT Jamparing Masagi (pemegang hak cipta menunggu konfirmasi legal)
#
# Program ini adalah perangkat lunak bebas: Anda dapat mendistribusikan ulang
# dan/atau mengubahnya di bawah ketentuan GNU General Public License versi 3
# atau (sesuai pilihan Anda) versi yang lebih baru. Lihat LICENSE.txt di root repo.
import json, os, ssl, sys, time, urllib.request, urllib.error, http.cookiejar
from datetime import datetime

OUT = os.environ.get("UNIFI_OUT", "/data/unifi_clients.json")
CONF = os.environ.get("UNIFI_CONF", "/data/unifi_config.json")

def load_controllers():
    # Format baru: {"controllers": [{id, name, url, user, pass, site, verify_tls, enabled}]}
    # Format lama (satu controller): {url, user, pass, site, verify_tls}
    # Tanpa file konfigurasi: belum ada controller (daftar kosong)
    try:
        c = json.load(open(CONF))
    except FileNotFoundError:
        return []
    if "controllers" not in c:
        c = {"controllers": [dict(c, id="c1", name=c.get("name") or "Controller 1")]}
    out = []
    for x in c["controllers"]:
        if x.get("enabled", True) is False:
            continue
        out.append({"id": str(x["id"]), "name": x.get("name") or str(x["id"]), "src": "gui",
                    "url": x["url"].rstrip("/"), "user": x["user"], "pass": x["pass"],
                    "site": x["site"], "verify": bool(x.get("verify_tls"))})
    return out

class Session:
    def __init__(self, conf):
        self.conf = conf
        ctx = ssl.create_default_context()
        if not conf["verify"]:
            ctx.check_hostname = False
            ctx.verify_mode = ssl.CERT_NONE
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
            urllib.request.HTTPSHandler(context=ctx))

    def login(self):
        body = json.dumps({"username": self.conf["user"], "password": self.conf["pass"]}).encode()
        req = urllib.request.Request(self.conf["url"] + "/api/login", body, {"Content-Type": "application/json"})
        self.opener.open(req, timeout=10).read()

    def get(self, path):
        for attempt in (1, 2):
            try:
                return json.load(self.opener.open(self.conf["url"] + path, timeout=15))["data"]
            except urllib.error.HTTPError as e:
                if e.code != 401 or attempt == 2:
                    raise
                self.login()

def build(s):
    site, ctl = s.conf["site"], s.conf["name"]
    stas = [c for c in s.get(f"/api/s/{site}/stat/sta")
            if not c.get("is_wired") and c.get("ap_mac")]
    devs = [d for d in s.get(f"/api/s/{site}/stat/device") if d.get("type") == "uap"]
    clients = []
    for c in stas:
        dl = int((c.get("tx_bytes-r") or 0) * 8)
        ul = int((c.get("rx_bytes-r") or 0) * 8)
        clients.append({
            "hostname": c.get("hostname") or c.get("name") or c.get("oui") or "-",
            "ip": c.get("ip") or c.get("last_ip") or "-",
            "mac": c["mac"], "user": "", "ap_mac": c["ap_mac"], "controller": ctl,
            "download_bps": dl, "upload_bps": ul, "total_bps": dl + ul})
    aps = []
    for d in devs:
        mine = [c for c in clients if c["ap_mac"] == d["mac"]]
        dl = sum(c["download_bps"] for c in mine)
        ul = sum(c["upload_bps"] for c in mine)
        aps.append({"name": d.get("name") or d["mac"], "mac": d["mac"],
                    "ip": d.get("ip") or "-", "clients": len(mine), "controller": ctl,
                    "download_bps": dl, "upload_bps": ul, "total_bps": dl + ul})
    return aps, clients

def write(data):
    tmp = OUT + ".tmp"
    with open(tmp, "w") as f:
        json.dump(data, f)
    os.chmod(tmp, 0o644)
    os.replace(tmp, OUT)

sessions, cache = {}, {}

def run():
    try:
        confs = load_controllers()
    except Exception as e:
        print("ERR config:", repr(e), file=sys.stderr, flush=True)
        return False
    aps, clients, status = [], [], []
    for conf in confs:
        st = {"id": conf["id"], "name": conf["name"], "src": conf["src"], "user": conf["user"],
              "url": conf["url"], "site": conf["site"], "ok": False, "stale": False,
              "error": None, "aps": 0, "clients": 0}
        try:
            s = sessions.get(conf["id"])
            if s is None or s.conf != conf:
                s = sessions[conf["id"]] = Session(conf)
            a, c = build(s)
            cache[conf["id"]] = (a, c)
            st["ok"] = True
        except Exception as e:
            st["error"] = repr(e)[:200]
            st["stale"] = conf["id"] in cache
            a, c = cache.get(conf["id"], ([], []))
            print("ERR", conf["name"] + ":", repr(e), file=sys.stderr, flush=True)
        st["aps"], st["clients"] = len(a), len(c)
        aps += a
        clients += c
        status.append(st)
    ids = {c["id"] for c in confs}
    for k in [k for k in list(sessions) + list(cache) if k not in ids]:
        sessions.pop(k, None)
        cache.pop(k, None)
    try:
        write({
            "updated": datetime.now().astimezone().isoformat(timespec="seconds"),
            "controllers": status,
            "aps": sorted(aps, key=lambda x: x["total_bps"], reverse=True),
            "clients": sorted(clients, key=lambda x: x["total_bps"], reverse=True),
        })
    except Exception as e:
        print("ERR tulis:", repr(e), file=sys.stderr, flush=True)
        return False
    ok = sum(1 for st in status if st["ok"])
    print(datetime.now().strftime("%H:%M:%S"), "OK", len(aps), "AP,", len(clients), "client,", ok, "/", len(status), "controller", flush=True)
    return ok == len(status)

interval = int(sys.argv[1]) if len(sys.argv) > 1 else 0
ok = run()
while interval:
    time.sleep(interval)
    run()
sys.exit(0 if ok else 1)
