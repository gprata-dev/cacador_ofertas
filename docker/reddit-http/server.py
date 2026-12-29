from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import re
import subprocess

from curl_cffi import requests
from webcontinental import WEBCONTINENTAL_URL, WebcontinentalClient


REDDIT_URL = "https://www.reddit.com/r/FreeGameFindings/new/"
AMAZON_URL = "https://www.amazon.com.br/dp/"
webcontinental_client = WebcontinentalClient()


class HttpHandler(BaseHTTPRequestHandler):
    def do_GET(self):
        if self.path == "/health":
            self.respond(200, b"ok")
            return

        if self.path == "/webcontinental/box":
            try:
                result = webcontinental_client.fetch_featured_box(self.headers.get("X-Webcontinental-Data", ""))
                self.respond(200, json.dumps(result, ensure_ascii=False).encode(), "application/json; charset=utf-8")
                print(f"Webcontinental: {result['status']} ({result['boxes_count']} imagens)", flush=True)
            except (ValueError, RuntimeError, OSError, subprocess.SubprocessError, requests.RequestsError) as error:
                self.respond(502, b"Falha ao consultar ou reconhecer a primeira caixa.")
                print(f"Falha no detector Webcontinental ({type(error).__name__}).", flush=True)
            return

        amazon = re.fullmatch(r"/amazon/([A-Z0-9]{10})", self.path)
        if self.path == "/posts":
            source = "Reddit"
            url = REDDIT_URL
            headers = {
                name: self.headers[name]
                for name in ("Cookie", "User-Agent")
                if self.headers.get(name)
            }
        elif amazon:
            source = "Amazon"
            url = AMAZON_URL + amazon[1]
            headers = {"Accept-Language": "pt-BR,pt;q=0.9,en;q=0.8"}
        elif self.path == "/webcontinental":
            source = "Webcontinental"
            url = WEBCONTINENTAL_URL
            headers = {"Accept-Language": "pt-BR,pt;q=0.9,en;q=0.8"}
        else:
            self.respond(404, b"Not found")
            return

        try:
            response = requests.get(
                url,
                impersonate="chrome",
                headers=headers,
                timeout=20,
                allow_redirects=False,
            )
        except requests.RequestsError:
            self.respond(502, f"Falha no cliente HTTP ao consultar {source}.".encode())
            print(f"Falha de transporte ao consultar {source}.", flush=True)
            return

        self.respond(response.status_code, response.content)
        print(f"{source} HTTP {response.status_code}", flush=True)

    def respond(self, status, body, content_type="text/html; charset=utf-8"):
        self.send_response(status)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, format, *args):
        pass


if __name__ == "__main__":
    ThreadingHTTPServer(("0.0.0.0", 8080), HttpHandler).serve_forever()
