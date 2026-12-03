# Developer reference

## Functions

| Function | Returns |
| --- | --- |
| `customgeoblock()` | the `CustomGeoBlock\Plugin` instance |
| `customgeoblock_visitor()` | array of the current visitor's resolved attributes (`country`, `continent`, `subdivisions`, `city`, `asn`, `network_provider`, `languages`, `vpn`, `proxy`, `tor`, `datacenter`, `pref_language`, `pref_region`, …). Calling it resolves every attribute, including database lookups. |
| `customgeoblock_selector( $args )` | selector HTML (same arguments as the shortcode) |
| `customgeoblock_enforcement_disabled()` | bool |

## Filters

| Filter | Arguments | Use |
| --- | --- | --- |
| `customgeoblock_pre_decision` | `null`, `Visitor`, `RequestInfo` | return a `Rules\Decision` to short-circuit evaluation |
| `customgeoblock_decision` | `Decision`, `Visitor`, `RequestInfo` | change the final decision |
| `customgeoblock_is_protected_request` | `bool`, site-relative path | exempt more requests |
| `customgeoblock_geo_lookup` | record array, IP, context | adjust geolocation results |
| `customgeoblock_network_classification` | results, IP, context | adjust VPN / proxy / Tor / datacenter results |
| `customgeoblock_template_vars` | vars, template name | data passed to block / maintenance / welcome templates |
| `customgeoblock_examples` | examples | add or remove example-library entries |
| `customgeoblock_required_capability` | capability | capability behind `manage_customgeoblock` (default `manage_options`) |
| `customgeoblock_data_dir` | path | database directory |

## Actions

| Action | Arguments |
| --- | --- |
| `customgeoblock_loaded` | `Plugin` |
| `customgeoblock_register_conditions` | `ConditionRegistry` |
| `customgeoblock_register_geo_providers` | `GeoResolver` |
| `customgeoblock_register_network_providers` | `NetworkClassifier` |
| `customgeoblock_before_response` | `Decision`, `Visitor`, `RequestInfo` |
| `customgeoblock_page_replaced` | page id, original URL, status |
| `customgeoblock_no_store` | — (a response was marked uncacheable) |
| `customgeoblock_rules_updated` | rules |
| `customgeoblock_settings_updated` | settings |
| `customgeoblock_migrated` | from version, to version |

## Custom condition

```php
add_action( 'customgeoblock_register_conditions', function ( $registry ) {
	$registry->register( 'utm_source', array(
		'label'     => 'UTM source',
		'group'     => 'request',
		'operators' => array( 'in' ),
		'value'     => 'tags',
		// Return true, false, or null for "unknown".
		'callback'  => function ( array $condition, $visitor, $request ) {
			parse_str( (string) $request->query, $q );
			return isset( $q['utm_source'] ) && in_array( $q['utm_source'], $condition['value'], true );
		},
	) );
} );
```

## Template overrides

Copy `templates/blocked.php`, `maintenance.php` or `welcome.php` to `your-theme/customgeoblock/` and edit. Variables are in `$cgb` (title, message, status, contact URL, countdown target…). These templates are standalone documents (no `wp_head()`), so themes and caches cannot inject content into a block page.

## Architecture

See [adr/](adr/) for the main design decisions.
