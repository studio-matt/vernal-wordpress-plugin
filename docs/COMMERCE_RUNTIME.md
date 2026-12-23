# Vernal Commerce runtime (plugin)

Plugin name remains **Vernal Contentum Bridge**.

## Local execution
Published Commerce configuration is stored in WordPress options and evaluated locally. Shopper checkout does not call Vernal.

## Independent disable
WP Admin → Vernal → Commerce can disable Shipping Rules or Checkout Designer independently.

Disabling a Commerce module preserves:
- Wishes gateway registration and payment component
- Existing payment sessions and callbacks
- Vernal WordPress connection
- Content and publishing functionality

Disabling Checkout Designer restores native WooCommerce checkout presentation.

## Full plugin deactivation
Deactivating Vernal Contentum Bridge unloads Wishes, because this plugin provides that gateway. Full plugin deactivation is not a Commerce rollback strategy.

## Shipping
Commerce registers `vernal_commerce`. Existing methods, including Flexible Shipping, stay available unless the published config lists them in `woocommerce.replace_method_ids`. When replacement is configured, listed methods are removed from the package, stale selections are invalidated, and the Vernal rate is selected automatically. Unlisted methods remain available. Rollback/disable restores previous behavior.

## Publication
REST `POST /vernal-contentum/v1/commerce/publish` requires `X-API-Key` and HMAC headers binding site, module, expected version, timestamp, nonce, and body hash.
