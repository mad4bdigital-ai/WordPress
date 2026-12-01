# Dynamic Term Image CSS Bridge

## Why this module exists

JetEngine's `jet-term-image` dynamic tag can resolve a term's image value while Elementor omits the corresponding dynamic background CSS for translated `WP_Term` listing items. The result is a valid image field and URL, but no background-image declaration in the rendered listing item.

## Runtime behavior

- Hooks `jet-engine/listings/frontend/listing-item-content`.
- Reads the listing template's Elementor JSON and discovers `jet-term-image` background tags.
- Matches the tag taxonomy to the current term taxonomy.
- Resolves the configured term meta field through JetEngine's image helper.
- Adds only the missing `background-image` declaration to the corresponding Elementor element.
- Preserves existing inline styles and does not write to the database or mutate templates.

The module is site-agnostic and only acts when a matching JetEngine term-image background tag is present.

## Validation

Run the contract test with:

```bash
wp eval-file wp-content/plugins/mad4b-jetengine/tests/term-image-css-bridge.php
```
