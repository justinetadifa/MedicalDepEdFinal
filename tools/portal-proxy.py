import http.client
import os
import posixpath
import sys
import urllib.parse
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

UPSTREAM_HOST = "127.0.0.1"
UPSTREAM_PORT = int(os.environ.get("XAMPP_PORT", "80"))
UPSTREAM_PREFIX = "/deped-medical-v2/public"
LISTEN_HOST = "127.0.0.1"
LISTEN_PORT = int(os.environ.get("PORTAL_PROXY_PORT", "8090"))

HOP_BY_HOP = {
    "connection",
    "keep-alive",
    "proxy-authenticate",
    "proxy-authorization",
    "te",
    "trailers",
    "transfer-encoding",
    "upgrade",
    "host",
}


def map_path(raw_path: str):
    parsed = urllib.parse.urlsplit(raw_path)
    path = parsed.path or "/"
    query = parsed.query

    if path == UPSTREAM_PREFIX or path.startswith(UPSTREAM_PREFIX + "/"):
        path = path[len(UPSTREAM_PREFIX):] or "/"

    decoded = urllib.parse.unquote(path)
    if "\\" in decoded or "\x00" in decoded or ".." in decoded.split("/"):
        return None

    norm = posixpath.normpath(decoded)
    if not norm.startswith("/"):
        return None

    # Strictly allow ONLY the Employee Health Portal public entry point and assets.
    # /phpmyadmin, /dashboard, /app, /database, and other htdocs paths always return 404.
    if norm in ("/", "/index.php"):
        target = UPSTREAM_PREFIX + "/index.php"
    elif norm == "/favicon.ico":
        target = UPSTREAM_PREFIX + "/favicon.ico"
    elif norm.startswith("/assets/") and "/." not in norm:
        target = UPSTREAM_PREFIX + norm
    else:
        return None

    if query:
        target = f"{target}?{query}"
    return target


class PortalProxyHandler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, fmt, *args):
        sys.stdout.write(f"[proxy] {fmt % args}\n")
        sys.stdout.flush()

    def _relay(self):
        target = map_path(self.path)
        if target is None:
            body = b"404 Not Found\n"
            self.send_response(404)
            self.send_header("Content-Type", "text/plain; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.send_header("Connection", "close")
            self.end_headers()
            if self.command != "HEAD":
                self.wfile.write(body)
            return

        content_len = int(self.headers.get("Content-Length", "0") or "0")
        if content_len > 25 * 1024 * 1024:
            body = b"413 Payload Too Large\n"
            self.send_response(413)
            self.send_header("Content-Type", "text/plain; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.send_header("Connection", "close")
            self.end_headers()
            self.wfile.write(body)
            return

        req_body = self.rfile.read(content_len) if content_len > 0 else None

        fwd_headers = {}
        for k, v in self.headers.items():
            kl = k.lower()
            if kl in HOP_BY_HOP or kl == "accept-encoding":
                continue
            fwd_headers[k] = v
        fwd_headers["Host"] = f"{UPSTREAM_HOST}:{UPSTREAM_PORT}"
        fwd_headers["X-Forwarded-Proto"] = self.headers.get("X-Forwarded-Proto", "https")
        fwd_headers["Accept-Encoding"] = "identity"

        conn = http.client.HTTPConnection(UPSTREAM_HOST, UPSTREAM_PORT, timeout=120)
        try:
            conn.request(self.command, target, body=req_body, headers=fwd_headers)
            resp = conn.getresponse()
            resp_body = resp.read()

            self.send_response(resp.status, resp.reason)
            for k, v in resp.getheaders():
                kl = k.lower()
                if kl in HOP_BY_HOP or kl == "content-length":
                    continue
                self.send_header(k, v)
            self.send_header("Content-Length", str(len(resp_body)))
            self.send_header("Connection", "close")
            self.end_headers()
            if self.command != "HEAD" and resp_body:
                self.wfile.write(resp_body)
        except Exception as exc:
            err = f"502 Bad Gateway: {exc}\n".encode("utf-8", errors="replace")
            self.send_response(502)
            self.send_header("Content-Type", "text/plain; charset=utf-8")
            self.send_header("Content-Length", str(len(err)))
            self.send_header("Connection", "close")
            self.end_headers()
            if self.command != "HEAD":
                self.wfile.write(err)
        finally:
            conn.close()

    def do_GET(self):
        self._relay()

    def do_POST(self):
        self._relay()

    def do_HEAD(self):
        self._relay()


if __name__ == "__main__":
    server = ThreadingHTTPServer((LISTEN_HOST, LISTEN_PORT), PortalProxyHandler)
    sys.stdout.write(f"Portal-scoped proxy listening on http://{LISTEN_HOST}:{LISTEN_PORT} -> Apache {UPSTREAM_PREFIX}\n")
    sys.stdout.flush()
    server.serve_forever()
