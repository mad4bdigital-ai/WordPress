"""Loopback-only Nginx auth_request prototype; never bind publicly."""
import sqlite3
from http.server import BaseHTTPRequestHandler, HTTPServer
from gateway_auth import GatewayAuthorizer

class GatewayAuthHandler(BaseHTTPRequestHandler):
    authorizer = None

    def log_message(self, *args):
        pass  # No tokens, paths, or user-supplied headers in access logs.

    def do_GET(self):
        if self.path != '/internal/authorize':
            return self.respond(404)
        # Only trusted Nginx configuration may supply these headers; loopback-only is
        # not an authentication boundary against other local processes.
        method = self.headers.get('X-Original-Method', '')
        path = self.headers.get('X-Original-URI', '')
        authorization = self.headers.get('Authorization', '')
        installation = self.authorizer.authorize(method, path, authorization)
        self.respond(204 if installation else 403)

    def do_POST(self):
        self.respond(405)

    def respond(self, status):
        self.send_response(status)
        self.send_header('Cache-Control', 'no-store')
        self.send_header('Content-Length', '0')
        self.end_headers()


def make_server(db_path, port=0):
    db = sqlite3.connect('file:'+db_path+'?mode=rw', uri=True, check_same_thread=False)
    handler = type('BoundGatewayAuthHandler',(GatewayAuthHandler,),{
        'authorizer':GatewayAuthorizer(db)})
    return HTTPServer(('127.0.0.1',port),handler),db

if __name__ == '__main__':
    raise SystemExit('Prototype only; do not run as a public service.')
