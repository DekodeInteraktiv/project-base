# Security sniffs

The project has its own PHPCS sniffs that catch security mistakes before they are merged. They run with `composer lint` and in the PHP CodeSniffer workflow, so a pull request that breaks one does not pass.

| Sniff                                    | Requires                                                      |
| ---------------------------------------- | ------------------------------------------------------------- |
| `Dekode.Security.RestPermissionCallback` | A capability check on every `register_rest_route()` endpoint. |

## Structure

```
tools/phpcs/Dekode/
  ruleset.xml                              # Makes the folder a PHPCS standard
  Sniffs/Security/
    RestPermissionCallbackSniff.php        # Dekode.Security.RestPermissionCallback
```

`phpcs.xml.dist` includes the folder, and every sniff in `Sniffs/` is part of the standard.

## Adding a sniff

1. Create `tools/phpcs/Dekode/Sniffs/Security/<Name>Sniff.php` with the class `<Name>Sniff` in the namespace `Dekode\Sniffs\Security`. PHPCS picks it up as `Dekode.Security.<Name>`, with no change to `phpcs.xml.dist`.
2. Report what blocks a merge as an error. The CI run hides warnings.
3. Add the sniff to the table above and give it a section below.

## Silencing a sniff

A sniff is silenced for one line, with its full error code and the reason, so the exception is part of the code review:

```php
// phpcs:ignore Dekode.Security.<Sniff>.<Code> -- <reason>
```

## RestPermissionCallback

Fails when an endpoint registered with `register_rest_route()` can be reached without a capability check.

| Code                | Level   | Reported when                                                                                                                                                                                 |
| ------------------- | ------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Missing`           | error   | An endpoint has no `permission_callback`, or it is `null`. WordPress treats the endpoint as public.                                                                                           |
| `Public`            | error   | The callback is `__return_true`, or a function that only returns `true`.                                                                                                                      |
| `NoCapabilityCheck` | error   | The callback is `is_user_logged_in`, or a closure, function or method in the same file that never checks a capability. Being logged in or sending a valid nonce does not authorise a request. |
| `Undetermined`      | warning | The route arguments are not a literal array (a variable, a function call, a spread), so they can not be read.                                                                                 |

A callback passes when it calls `current_user_can()`, `user_can()`, `author_can()`, `is_super_admin()` or `WP_User::has_cap()`, directly or through a function or method declared in the same file.

```php
\register_rest_route(
	'project/v1',
	'/members/(?P<id>\d+)',
	[
		'methods'             => \WP_REST_Server::EDITABLE,
		'callback'            => __NAMESPACE__ . '\\update_member',
		'permission_callback' => fn( \WP_REST_Request $request ) => \current_user_can( 'edit_user', $request['id'] ),
	]
);
```

### Public endpoints

An endpoint that is meant to be public says so on the line above the callback:

```php
// phpcs:ignore Dekode.Security.RestPermissionCallback.Public -- Payment webhook, the signature is verified in the callback.
'permission_callback' => '__return_true',
```

### Capability helpers in other files

The sniff reads one file at a time. A callback that is declared in another file, or that calls a method of another class, a parent or a function from another namespace, is not reported, because the check may happen there.

A callback that calls a helper from the same namespace declared in another file is reported, as the helper looks like any WordPress function. Register such helpers in `phpcs.xml.dist`:

```xml
<rule ref="Dekode.Security.RestPermissionCallback">
	<properties>
		<property name="custom_capability_functions" type="array">
			<element value="can_manage_members" />
		</property>
	</properties>
</rule>
```

### Limits

The sniff is static and reads PHP in this repository only. It does not check that the capability is the right one, it does not see routes registered by third-party plugins, and it does not judge permission methods inherited from a parent class or a trait. The `Undetermined` warning shows up locally only.
