"""Fail-closed offline Nginx integration preflight, never edits production config."""
import re


def inspect_gateway_config(config):
    """Conservative checks for current Basic-auth topology; reject unknown layouts."""
    if not isinstance(config, str):
        raise ValueError('config must be text')
    required = (
        r'location\s+/\s*\{',
        r'auth_basic\s+"Firecrawl private production API"\s*;',
        r'auth_basic_user_file\s+/etc/nginx/auth/\.htpasswd\s*;',
        r'proxy_pass\s+http://api:3002\s*;',
        r'location\s*=\s*/\.well-known/mad4b-provider-capabilities\s*\{',
        r'"enrollment_available":false',
    )
    return all(re.search(pattern, config) for pattern in required)


def integration_checklist():
    return (
        'Keep existing location / Basic Auth unchanged until sidecar rollout is verified.',
        'Mount the private Unix socket only into the gateway container; set group ownership.',
        'Configure auth_request only on a dedicated exact /v1/scrape Bearer path.',
        'Nginx must overwrite internal X-Original-Method and X-Original-URI headers.',
        'Never forward caller-controlled internal headers to the sidecar.',
        'Verify Nginx auth_request module and Unix socket proxy syntax with nginx -t.',
        'Verify Basic Auth still works and Bearer fails closed after sidecar outage.',
        'Do not set enrollment_available=true before remote external-site E2E passes.',
    )
