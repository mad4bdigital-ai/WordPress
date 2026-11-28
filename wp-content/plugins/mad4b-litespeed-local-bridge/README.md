# MAD4B local-first CSS and VPI bridge

This WordPress plugin works on MAD4B companies in **staging or production**.
It discovers the canonical origin, environment, UUID and locale at runtime.
No tenant host, UUID, WPML language list or exact plugin release is embedded in the runtime.
A missing or conflicting company identity fails closed to native CSS delivery.

## Ownership

- **Page cache:** the site's existing Nginx/LiteSpeed policy. This plugin does not create or configure a cache.
- **CSS bundling:** LiteSpeed Cache remains the sole CSS combination owner.
- **CSS experiments:** MU336 validates company identity and prevents conflicting optimizers. MU335 reads only same-site, unexpired worker-certified CSS entries keyed by locale, URL and device. Unverified CSS loads normally. MU334 is an inert deprecated compatibility facade.
- **VPI:** locally certified, device-specific viewport image lists are forwarded to LiteSpeed's existing lazy-loader. Remote QUIC VPI jobs for this company's URLs are suppressed; without local evidence, native lazy loading applies. No second image lazy-loader.
- **Critical CSS:** local worker certification is separate; enabling LiteSpeed's cloud-dependent CCSS/UCSS makes the local CSS authority fail closed. The plugin never connects to QUIC.cloud.
- **CDN, image conversion and LQIP:** not provided by this bridge. Configure local alternatives separately.

## Identity and manifests

The canonical site origin comes from WordPress `home`. Company UUID comes from
`mad4b_scp_brand_context_profile_v1` and optional tenant binding constants.
If the local Site Profile exposes a status check, it must verify origin,
environment, deployment binding and UUID. The manifest must contain the same
`site_host` and `site_uuid`; cross-company manifests are rejected.

No manifest is automatically certified by this plugin. A browser-based local
worker must produce evidence for the exact page, device, language, source
versions, assets, CSS layout, FCP/LCP/CLS and cache epoch before MU335 may
change load priority. Until certification, native WordPress/LiteSpeed CSS is
retained. No special mobile CSS is enabled merely because a cache variant
exists.

## Rollout

Activate the plugin on the intended company and keep experimental policies
unpublished until its tests pass. Review mobile and desktop, each active WPML
locale, guest cache variants, LCP and booking/filter interactions.
Production deployments require normal company deployment and rollback.

Standalone provider/bridge tests: `php tests/contract.php`.
Admin-only status: `/wp-json/mad4b/v1/litespeed-provider`.
