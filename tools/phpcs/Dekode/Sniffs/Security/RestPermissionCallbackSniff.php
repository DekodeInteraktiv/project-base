<?php
/**
 * Sniff: RestPermissionCallback
 *
 * Requires every endpoint registered with register_rest_route() to have a
 * permission_callback that checks a capability.
 *
 * @package Dekode
 */

declare( strict_types = 1 );

namespace Dekode\Sniffs\Security;

use PHP_CodeSniffer\Util\Tokens;
use PHPCSUtils\Utils\Arrays;
use PHPCSUtils\Utils\Conditions;
use PHPCSUtils\Utils\GetTokensAsString;
use PHPCSUtils\Utils\PassedParameters;
use PHPCSUtils\Utils\TextStrings;
use PHPCSUtils\Utils\UseStatements;
use WordPressCS\WordPress\AbstractFunctionParameterSniff;

/**
 * Class RestPermissionCallbackSniff
 */
final class RestPermissionCallbackSniff extends AbstractFunctionParameterSniff {

	/**
	 * The callback checks a capability.
	 */
	private const string CHECKED = 'checked';

	/**
	 * The callback hands over to code outside this file, which may check a capability.
	 */
	private const string UNKNOWN = 'unknown';

	/**
	 * The callback does not check a capability.
	 */
	private const string UNCHECKED = 'unchecked';

	/**
	 * Functions and methods that check a capability.
	 */
	private const array CAPABILITY_FUNCTIONS = [
		'author_can',
		'current_user_can',
		'current_user_can_for_blog',
		'current_user_can_for_site',
		'has_cap',
		'is_super_admin',
		'user_can',
		'user_can_for_site',
	];

	/**
	 * WP_REST_Request methods, which read the request and never check a capability.
	 */
	private const array REQUEST_METHODS = [
		'get_body',
		'get_body_params',
		'get_file_params',
		'get_header',
		'get_headers',
		'get_json_params',
		'get_method',
		'get_param',
		'get_params',
		'get_query_params',
		'get_route',
		'get_url_params',
		'has_param',
	];

	/**
	 * Project functions or methods that check a capability, set from the ruleset.
	 *
	 * @var string[]
	 */
	public $custom_capability_functions = [];

	/**
	 * The group name for this group of functions.
	 *
	 * @var string
	 */
	protected $group_name = 'rest_routes';

	/**
	 * Functions this sniff is looking for.
	 *
	 * @var array<string, bool>
	 */
	protected $target_functions = [
		'register_rest_route' => true,
	];

	/**
	 * Process the parameters of a register_rest_route() call.
	 *
	 * @param int    $stack_ptr       The position of the current token in the stack.
	 * @param string $group_name      The name of the group which was matched.
	 * @param string $matched_content The token content (function name) which was matched in lowercase.
	 * @param array  $parameters      Array with information about the parameters.
	 */
	public function process_parameters( $stack_ptr, $group_name, $matched_content, $parameters ): void {
		$args = PassedParameters::getParameterFromStack( $parameters, 3, 'args' );
		if ( false === $args ) {
			return;
		}

		$items = $this->get_array_items( $args['start'], $args['end'] );
		if ( false === $items ) {
			$this->add_undetermined_warning( $stack_ptr );
			return;
		}

		// A single endpoint: the arguments are the endpoint itself.
		if ( \array_intersect( [ 'callback', 'methods', 'permission_callback' ], \array_column( $items, 'key' ) ) ) {
			$this->check_endpoint( $items, $stack_ptr, $stack_ptr );
			return;
		}

		// Multiple endpoints: every item without a string key is an endpoint.
		foreach ( $items as $item ) {
			if ( \is_string( $item['key'] ) && ! \is_numeric( $item['key'] ) ) {
				continue;
			}

			$endpoint = false === $item['key'] ? false : $this->get_array_items( $item['start'], $item['end'] );
			if ( false === $endpoint ) {
				$this->add_undetermined_warning( $item['start'] );
				continue;
			}

			$this->check_endpoint( $endpoint, $item['start'], $stack_ptr );
		}
	}

	/**
	 * Check a single endpoint definition.
	 *
	 * @param array<int, array{key: string|false|null, start: int, end: int}> $items      The items of the endpoint array.
	 * @param int                                                             $report_ptr The token to report a missing callback on.
	 * @param int                                                             $call_ptr   The register_rest_route() token.
	 */
	private function check_endpoint( array $items, int $report_ptr, int $call_ptr ): void {
		$keys = \array_column( $items, 'key' );
		$item = \array_search( 'permission_callback', $keys, true );

		if ( false !== $item ) {
			$this->check_callback( $items[ $item ]['start'], $items[ $item ]['end'], $call_ptr );
			return;
		}

		// A computed key or a spread could be the permission callback.
		if ( \in_array( false, $keys, true ) ) {
			$this->add_undetermined_warning( $report_ptr );
			return;
		}

		$this->add_missing_error( $report_ptr );
	}

	/**
	 * Check the value of a permission_callback.
	 *
	 * @param int $start    The first token of the value.
	 * @param int $end      The last token of the value.
	 * @param int $call_ptr The register_rest_route() token.
	 */
	private function check_callback( int $start, int $end, int $call_ptr ): void {
		$first = $this->phpcsFile->findNext( Tokens::$emptyTokens, $start, $end + 1, true );
		if ( false === $first ) {
			return;
		}

		$value     = \trim( GetTokensAsString::compact( $this->phpcsFile, $start, $end, true ) );
		$class_ptr = Conditions::getLastCondition( $this->phpcsFile, $call_ptr, Tokens::$ooScopeTokens );
		$name      = 'closure';

		if ( 'null' === \strtolower( $value ) ) {
			$this->add_missing_error( $first );
			return;
		}

		if ( \preg_match( '/^(?:[\'"]\\\\*__return_true[\'"]|\\\\?__return_true\s*\(\s*\.\.\.\s*\))$/i', $value ) ) {
			$this->add_public_error( $first );
			return;
		}

		if ( \preg_match( '/^[\'"]\\\\*is_user_logged_in[\'"]$/i', $value ) ) {
			$this->add_no_capability_error( $first, 'is_user_logged_in()' );
			return;
		}

		// Closures and arrow functions.
		$function = $first;
		if ( T_STATIC === $this->tokens[ $first ]['code'] ) {
			$function = $this->phpcsFile->findNext( Tokens::$emptyTokens, $first + 1, $end + 1, true ) ?: $first;
		}

		if ( ! \in_array( $this->tokens[ $function ]['code'], [ T_CLOSURE, T_FN ], true ) ) {
			// A method of this class or a function, as a callable array, a string or a first-class callable.
			$owner = '(?:\$this|self::class|static::class|__CLASS__)';
			if ( \preg_match( '/^(?:array\s*\(|\[)\s*' . $owner . '\s*,\s*[\'"](\w+)[\'"]\s*,?\s*[\])]$/i', $value, $matches )
				|| \preg_match( '/^(?:\$this\s*->|self\s*::|static\s*::)\s*(\w+)\s*\(\s*\.\.\.\s*\)$/i', $value, $matches )
			) {
				$function = $this->find_function( $matches[1], $class_ptr );
			} elseif ( \preg_match( '/^(?:__NAMESPACE__\s*\.\s*)?[\'"](?:\w*\\\\+)*(\w+)[\'"]$/', $value, $matches )
				|| \preg_match( '/^(?:namespace)?(?:\w*\\\\)*(\w+)\s*\(\s*\.\.\.\s*\)$/i', $value, $matches )
			) {
				$function = $this->find_function( $matches[1], false );
			} else {
				return;
			}

			if ( false === $function ) {
				return;
			}

			$name = $matches[1] . '()';
		}

		if ( ! isset( $this->tokens[ $function ]['scope_opener'], $this->tokens[ $function ]['scope_closer'] ) ) {
			return;
		}

		$visited = [ $function => true ];
		if ( self::UNCHECKED !== $this->check_body( $function, $visited ) ) {
			return;
		}

		$body = GetTokensAsString::noEmpties(
			$this->phpcsFile,
			$this->tokens[ $function ]['scope_opener'] + 1,
			$this->tokens[ $function ]['scope_closer'] - 1
		);

		if ( \in_array( \strtolower( $body ), [ 'true', 'returntrue;' ], true ) ) {
			$this->add_public_error( $first );
			return;
		}

		$this->add_no_capability_error( $first, $name );
	}

	/**
	 * Check whether a function body checks a capability, following calls to functions in this file.
	 *
	 * @param int              $function_ptr The function, closure or arrow function token.
	 * @param array<int, bool> $visited      The functions already checked.
	 *
	 * @return string One of the CHECKED, UNKNOWN or UNCHECKED constants.
	 */
	private function check_body( int $function_ptr, array &$visited ): string {
		$class_ptr   = Conditions::getLastCondition( $this->phpcsFile, $function_ptr, Tokens::$ooScopeTokens );
		$functions   = \array_merge( self::CAPABILITY_FUNCTIONS, \array_map( 'strtolower', (array) $this->custom_capability_functions ) );
		$name_tokens = \array_merge( Tokens::$emptyTokens, [ T_STRING, T_NS_SEPARATOR, T_NAMESPACE ] );
		$result      = self::UNCHECKED;

		for ( $ptr = $this->tokens[ $function_ptr ]['scope_opener'] + 1; $ptr < $this->tokens[ $function_ptr ]['scope_closer']; $ptr++ ) {
			if ( T_STRING !== $this->tokens[ $ptr ]['code'] ) {
				continue;
			}

			// The token before the name, and the token before the whole (qualified) name.
			$next      = $this->phpcsFile->findNext( Tokens::$emptyTokens, $ptr + 1, null, true );
			$prev      = $this->phpcsFile->findPrevious( Tokens::$emptyTokens, $ptr - 1, null, true );
			$name_prev = $this->phpcsFile->findPrevious( $name_tokens, $ptr - 1, null, true );
			if ( T_OPEN_PARENTHESIS !== $this->tokens[ $next ]['code'] || \in_array( $this->tokens[ $name_prev ]['code'], [ T_FUNCTION, T_NEW ], true ) ) {
				continue;
			}

			$name = \strtolower( $this->tokens[ $ptr ]['content'] );
			if ( \in_array( $name, $functions, true ) ) {
				return self::CHECKED;
			}

			if ( \in_array( $name, self::REQUEST_METHODS, true ) ) {
				continue;
			}

			$before = $this->phpcsFile->findPrevious( Tokens::$emptyTokens, $prev - 1, null, true );

			if ( \in_array( $this->tokens[ $prev ]['code'], [ T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON ], true ) ) {
				// Methods of other objects, parents and traits are out of sight.
				$called = \in_array( \strtolower( $this->tokens[ $before ]['content'] ), [ '$this', 'self', 'static' ], true )
					? $this->find_function( $name, $class_ptr )
					: false;
				$known  = false;
			} elseif ( T_NS_SEPARATOR === $this->tokens[ $prev ]['code'] && $before !== $name_prev ) {
				// A function in another namespace is out of sight.
				$called = false;
				$known  = false;
			} else {
				// Not found in this file: a WordPress or PHP function, unless it was imported.
				$called = $this->find_function( $name, false );
				$known  = ! $this->is_imported_function( $name );
			}

			if ( false === $called || ! isset( $this->tokens[ $called ]['scope_opener'] ) ) {
				$result = $known ? $result : self::UNKNOWN;
				continue;
			}

			if ( isset( $visited[ $called ] ) ) {
				continue;
			}

			$visited[ $called ] = true;
			$called_result      = $this->check_body( $called, $visited );
			if ( self::CHECKED === $called_result ) {
				return self::CHECKED;
			}

			if ( self::UNKNOWN === $called_result ) {
				$result = self::UNKNOWN;
			}
		}

		return $result;
	}

	/**
	 * Get the items of an array literal.
	 *
	 * @param int $start The first token of the expression.
	 * @param int $end   The last token of the expression.
	 *
	 * @return array<int, array{key: string|false|null, start: int, end: int}>|false The items, where key is null
	 *                                                                               without a key and false when
	 *                                                                               it can not be determined.
	 *                                                                               False when the expression is
	 *                                                                               not an array literal.
	 */
	private function get_array_items( int $start, int $end ): array|false {
		$first = $this->phpcsFile->findNext( Tokens::$emptyTokens, $start, $end + 1, true );
		$last  = $this->phpcsFile->findPrevious( Tokens::$emptyTokens, $end, $start - 1, true );
		$array = false === $first ? false : Arrays::getOpenClose( $this->phpcsFile, $first );

		if ( false === $array || $array['closer'] !== $last ) {
			return false;
		}

		$items = [];
		foreach ( PassedParameters::getParameters( $this->phpcsFile, $first ) as $item ) {
			$arrow       = Arrays::getDoubleArrowPtr( $this->phpcsFile, $item['start'], $item['end'] );
			$value_start = false === $arrow ? $item['start'] : $arrow + 1;
			$value_first = $this->phpcsFile->findNext( Tokens::$emptyTokens, $value_start, $item['end'] + 1, true );
			$key         = null;

			if ( false !== $arrow ) {
				$key = \trim( GetTokensAsString::compact( $this->phpcsFile, $item['start'], $arrow - 1, true ) );
				$key = \preg_match( '/^(?:\d+|\'[^\'$]*\'|"[^"$]*")$/', $key ) ? TextStrings::stripQuotes( $key ) : false;
			} elseif ( false !== $value_first && T_ELLIPSIS === $this->tokens[ $value_first ]['code'] ) {
				$key = false;
			}

			$items[] = [
				'key'   => $key,
				'start' => $value_start,
				'end'   => $item['end'],
			];
		}

		return $items;
	}

	/**
	 * Find a function or method declared in this file.
	 *
	 * @param string    $name      The function name.
	 * @param int|false $class_ptr The class the method belongs to, false for a function.
	 *
	 * @return int|false The function token, false when it is not declared in this file.
	 */
	private function find_function( string $name, int|false $class_ptr ): int|false {
		$ptr = -1;
		do {
			$ptr = $this->phpcsFile->findNext( T_FUNCTION, $ptr + 1 );
		} while ( false !== $ptr
			&& ( 0 !== \strcasecmp( (string) $this->phpcsFile->getDeclarationName( $ptr ), $name )
				|| Conditions::getLastCondition( $this->phpcsFile, $ptr, Tokens::$ooScopeTokens ) !== $class_ptr )
		);

		return $ptr;
	}

	/**
	 * Check whether a function is imported with a use statement.
	 *
	 * @param string $name The function name in lowercase.
	 */
	private function is_imported_function( string $name ): bool {
		for ( $ptr = $this->phpcsFile->findNext( T_USE, 0 ); false !== $ptr; $ptr = $this->phpcsFile->findNext( T_USE, $ptr + 1 ) ) {
			if ( ! UseStatements::isImportUse( $this->phpcsFile, $ptr ) ) {
				continue;
			}

			$imports = UseStatements::splitImportUseStatement( $this->phpcsFile, $ptr );
			if ( isset( \array_change_key_case( $imports['function'] )[ $name ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Report an endpoint without a permission callback.
	 *
	 * @param int $ptr The token to report on.
	 */
	private function add_missing_error( int $ptr ): void {
		$this->phpcsFile->addError(
			'REST endpoint has no permission_callback, which makes it public. Add a callback that checks a capability with current_user_can().',
			$ptr,
			'Missing'
		);
	}

	/**
	 * Report an endpoint that is open to everyone.
	 *
	 * @param int $ptr The token to report on.
	 */
	private function add_public_error( int $ptr ): void {
		$this->phpcsFile->addError(
			'REST endpoint is public: its permission_callback always returns true. Check a capability with current_user_can(), or if the endpoint is meant to be public, put "// phpcs:ignore Dekode.Security.RestPermissionCallback.Public -- <reason>" on the line above.',
			$ptr,
			'Public'
		);
	}

	/**
	 * Report a permission callback that does not check a capability.
	 *
	 * @param int    $ptr  The token to report on.
	 * @param string $name The name of the callback.
	 */
	private function add_no_capability_error( int $ptr, string $name ): void {
		$this->phpcsFile->addError(
			'The permission_callback %s does not check a capability. Being logged in or sending a valid nonce is not authorisation: call current_user_can().',
			$ptr,
			'NoCapabilityCheck',
			[ $name ]
		);
	}

	/**
	 * Report route arguments that can not be read statically.
	 *
	 * @param int $ptr The token to report on.
	 */
	private function add_undetermined_warning( int $ptr ): void {
		$this->phpcsFile->addWarning(
			'Could not determine the permission_callback of this REST route. Pass the route arguments as a literal array so they can be checked.',
			$ptr,
			'Undetermined'
		);
	}
}
