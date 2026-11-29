"""Generate an opt-in Nginx auth_request snippet; never changes live config."""
import re

SOCKET_PATTERN = re.compile(r'^/[-A-Za-z0-9_./]+\.sock$')


def render_candidate(socket_path='/run/mad4b-auth/authorize.sock'):
    if not SOCKET_PATTERN.fullmatch(socket_path) or '..' in socket_path.split('/'):
        raise ValueError('invalid socket path')
    return '''# CANDIDATE ONLY: insert within existing server after nginx -t and rollback planning.
# Exact scrape endpoint: either existing Basic Auth or scoped Bearer approval.
location = /v1/scrape {
    satisfy any;
    auth_basic "Firecrawl private production API";
    auth_basic_user_file /etc/nginx/auth/.htpasswd;
    auth_request /_mad4b_bearer_auth;
    # Non-POST methods must not reach upstream through this auth alternative.
    if ($request_method != POST) { return 405; }
    # Authorization is consumed at gateway; never forward either secret upstream.
    proxy_set_header Authorization "";
    proxy_set_header X-Original-Method "";
    proxy_set_header X-Original-URI "";
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-Proto http;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_http_version 1.1;
    proxy_set_header Connection "";
    proxy_pass http://api:3002;
}
location = /_mad4b_bearer_auth {
    internal;
    auth_basic off;
    proxy_pass_request_body off;
    proxy_set_header Content-Length "";
    # Exact /v1/scrape location supplies trusted constants, not subrequest variables.
    proxy_set_header X-Original-Method POST;
    proxy_set_header X-Original-URI /v1/scrape;
    proxy_set_header Authorization $http_authorization;
    proxy_set_header Host localhost;
    proxy_pass http://unix:''' + socket_path + ''':/internal/authorize;
}
'''
