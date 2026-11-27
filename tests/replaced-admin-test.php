<?php
/**
 * First receive onto a destination whose admin is not the source admin.
 *
 * After the users table is swapped, the destination login no longer has
 * jisento_migrate. The storage-suffix option is also replaced, which used to
 * hide the job token file and the live-url pin. The poll then returned 403 and
 * the front-end kept the destination theme (no CSS) because finish() could not
 * see the pin.
 *
 * Run: php tests/replaced-admin-test.php
 */

function current_user_can( $cap, ...$extra ) {
	unset( $extra );
	return ! empty( $GLOBALS['jisento_caps'][ (string) $cap ] );
}

$swap_root = sys_get_temp_dir() . '/jisento-swap-' . getmypid();
define( 'WP_CONTENT_DIR', $swap_root . '/wp-content' );
define( 'JISENTO_BASENAME', 'jisento-migration/jisento-migration.php' );
require __DIR__ . '/bootstrap.php';

error_reporting( E_ALL & ~E_DEPRECATED );

use Jisento\Migration\Api\Rest_Controller;
use Jisento\Migration\Core\Live_Url;
use Jisento\Migration\Jobs\Job_Runner;
use Jisento\Migration\Plugin;
use Jisento\Migration\Security\Capabilities;
use Jisento\Migration\Security\Job_Continuation;
use Jisento\Migration\Storage\Local_Storage;

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request implements ArrayAccess {
		private $params;
		private $method;

		public function __construct( $id, $method = 'GET' ) {
			$this->params = array( 'id' => $id );
			$this->method = $method;
		}

		public function get_method() {
			return $this->method;
		}

		public function offsetExists( $offset ) {
			return isset( $this->params[ $offset ] );
		}

		public function offsetGet( $offset ) {
			return isset( $this->params[ $offset ] ) ? $this->params[ $offset ] : null;
		}

		public function offsetSet( $offset, $value ) {
			$this->params[ $offset ] = $value;
		}

		public function offsetUnset( $offset ) {
			unset( $this->params[ $offset ] );
		}
	}
}

class Jisento_Swap_Wpdb {
	public $prefix     = 'wp_';
	public $users      = 'wp_users';
	public $options    = 'wp_options';
	public $last_error = '';
	public $insert_id  = 0;

	public function prepare( $query ) {
		return (string) $query;
	}

	public function query( $query ) {
		unset( $query );
		return 1;
	}

	public function get_var( $query ) {
		unset( $query );
		return null;
	}

	public function get_col( $query ) {
		unset( $query );
		return array();
	}

	public function get_results( $query ) {
		unset( $query );
		return array();
	}

	public function get_row( $query ) {
		unset( $query );
		return null;
	}

	public function insert( $table, $data, $format = null ) {
		unset( $table, $data, $format );
		return 1;
	}

	public function suppress_errors( $suppress = null ) {
		unset( $suppress );
		return false;
	}
}

class Jisento_Swap_Logger {
	public $messages = array();

	public function log( $migration_id, $stage, $operation, $item, $status, $message = '' ) {
		unset( $migration_id, $stage, $operation, $item, $status );
		$this->messages[] = (string) $message;
	}
}

class Jisento_Swap_Jobs {
	public $job;

	public function get( $id ) {
		return ( $this->job && $this->job->job_id === $id ) ? $this->job : null;
	}

	public function update( $job, $fields ) {
		unset( $fields );
		return $job;
	}
}

class Jisento_Swap_User {
	public $caps;
	public $granted = 0;

	public function __construct( array $caps ) {
		$this->caps = $caps;
	}

	public function has_cap( $cap ) {
		return ! empty( $this->caps[ $cap ] );
	}

	public function add_cap( $cap ) {
		$this->caps[ $cap ] = true;
		$this->granted++;
	}
}

$GLOBALS['wpdb']        = new Jisento_Swap_Wpdb();
$GLOBALS['jisento_caps'] = array();
unset( $_SERVER['HTTP_X_JISENTO_JOB_TOKEN'], $_SERVER['HTTP_X_JISENTO_DISPATCH'] );

$job_id = 'job_dest_01';
$GLOBALS['jisento_test_options']['jisento_storage_suffix'] = 'destsuf01';
$GLOBALS['jisento_test_options']['stylesheet']             = 'dest-theme';
$GLOBALS['jisento_test_options']['template']               = 'dest-theme';

$pin_path = Local_Storage::root_path() . '/live-url.json';
check(
	'destination storage folder is jisento-destsuf01',
	false !== strpos( str_replace( '\\', '/', $pin_path ), '/uploads/jisento-destsuf01/live-url.json' ),
	$pin_path
);

@mkdir( WP_CONTENT_DIR . '/themes/source-theme', 0777, true );
file_put_contents( WP_CONTENT_DIR . '/themes/source-theme/style.css', "/* Theme Name: Source */\n" );
wp_mkdir_p( dirname( $pin_path ) );
file_put_contents(
	$pin_path,
	wp_json_encode(
		array(
			'job_id'               => $job_id,
			'home'                 => 'https://destination.test',
			'siteurl'              => 'https://destination.test',
			'template'             => 'dest-theme',
			'stylesheet'           => 'dest-theme',
			'imported_template'    => 'source-theme',
			'imported_stylesheet'  => 'source-theme',
			'released'             => false,
		)
	)
);

if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
	define( 'WP_PLUGIN_DIR', dirname( rtrim( str_replace( '\\', '/', JISENTO_PATH ), '/' ) ) );
}
if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
	define( 'WPMU_PLUGIN_DIR', $swap_root . '/mu-plugins' );
}
$install = new ReflectionMethod( Live_Url::class, 'install_guard' );
$install->setAccessible( true );
$install->invoke( null );
$mu_php = WPMU_PLUGIN_DIR . '/jisento-live-url.php';
check( 'mu-plugin guard is installed while the import runs', is_file( $mu_php ) );

$logger       = new Jisento_Swap_Logger();
$jobs         = new Jisento_Swap_Jobs();
$plugin       = Plugin::instance();
$plugin->storage = new Local_Storage();
$plugin->logger  = $logger;
$plugin->jobs    = $jobs;

$job = (object) array(
	'job_id' => $job_id,
	'type'   => 'receive',
	'status' => 'completed',
	'stage'  => 'completed',
	'state'  => array(
		'db_swapped' => true,
	),
);
$jobs->job = $job;

$secret = Job_Continuation::issue( $job_id );
check( 'job token was stored under the destination suffix', is_string( $secret ) && 64 === strlen( $secret ), (string) $secret );

// The restored database carries the source site's suffix option. The destination
// admin (different id and login) no longer has jisento_migrate.
$GLOBALS['jisento_test_options']['jisento_storage_suffix'] = 'sourcesuf1';
$after_swap = str_replace( '\\', '/', Local_Storage::root_path() );
check(
	'swapped suffix option does not move the token or the pin',
	false !== strpos( $after_swap, '/jisento-destsuf01' ),
	$after_swap
);
check( 'suffix file writes the destination suffix back into the option', 'destsuf01' === get_option( 'jisento_storage_suffix' ) );
check( 'job token still matches for the destination browser', Job_Continuation::matches( $job_id, $secret ) );

file_put_contents( JISENTO_SUFFIX_FILE, 'sourcesuf1' );
check(
	'root cause: following the swapped suffix makes the job token miss',
	! Job_Continuation::matches( $job_id, $secret ) && 'job_token_mismatch' === Job_Continuation::token_failure( $job_id, $secret )
);
file_put_contents( JISENTO_SUFFIX_FILE, 'destsuf01' );
check( 'restoring the suffix file makes the job token match again', Job_Continuation::matches( $job_id, $secret ) );

$controller = new Rest_Controller();
$_SERVER['HTTP_X_JISENTO_JOB_TOKEN'] = $secret;
$start = $controller->admin_permission( new WP_REST_Request( $job_id, 'POST' ) );
check( 'starting a job still requires the capability', $start instanceof WP_Error );
$start_data = $start instanceof WP_Error ? $start->get_error_data() : array();
check(
	'start denial names the capability check',
	is_array( $start_data ) && isset( $start_data['check'] ) && 'capability' === $start_data['check']
);

$poll = $controller->job_permission( new WP_REST_Request( $job_id, 'GET' ) );
check( 'status poll is allowed by the job token without the old capability', true === $poll );

unset( $_SERVER['HTTP_X_JISENTO_JOB_TOKEN'] );
$_SERVER['HTTP_X_JISENTO_DISPATCH'] = Job_Continuation::issue_dispatch( $job_id );
$by_hmac = $controller->job_permission( new WP_REST_Request( $job_id, 'GET' ) );
check( 'status poll is allowed by the step HMAC without the old capability', true === $by_hmac );
$pause = $controller->job_permission( new WP_REST_Request( $job_id, 'POST' ) );
check( 'pause is not authorized by the step HMAC alone', $pause instanceof WP_Error );
unset( $_SERVER['HTTP_X_JISENTO_DISPATCH'] );

try {
	Job_Runner::finish( $job );
	check( 'finish() runs for a completed receive', true );
} catch ( \Throwable $e ) {
	check( 'finish() runs for a completed receive', false, $e->getMessage() );
}
check( 'finish() removes the live-url pin', ! is_file( $pin_path ) );
check( 'finish() removes the mu-plugin guard', ! is_file( $mu_php ) && ! is_file( WPMU_PLUGIN_DIR . '/jisento-live-url.json' ) );
check(
	'finish() activates the imported theme',
	'source-theme' === get_option( 'stylesheet' ) && 'source-theme' === get_option( 'template' ),
	(string) get_option( 'stylesheet' )
);

$denied = $controller->job_permission( new WP_REST_Request( $job_id, 'GET' ) );
check( 'final poll without a token is 403', $denied instanceof WP_Error );
$denied_data = $denied instanceof WP_Error ? $denied->get_error_data() : array();
check(
	'403 on a completed job reports job_status completed',
	is_array( $denied_data ) && isset( $denied_data['job_status'] ) && 'completed' === $denied_data['job_status'] && 'receive' === $denied_data['job_type']
);
$denied_message = $denied instanceof WP_Error ? $denied->get_error_message() : '';
check( '403 names the failing checks', false !== strpos( $denied_message, 'Failing check: capability, job_token_absent, dispatch_hmac_absent' ), $denied_message );
check( '403 tells the administrator what to do', false !== strpos( $denied_message, 'source site username and password' ) );
check( 'pin stays gone after the failed final poll', ! is_file( $pin_path ) && ! is_file( $mu_php ) );

$logged = implode( "\n", $logger->messages );
check( 'log names the failing check', false !== strpos( $logged, 'Permission denied. Failing check: capability, job_token_absent, dispatch_hmac_absent' ), $logged );
check( 'log does not contain the job token', false === strpos( $logged, $secret ) );

$admin = new Jisento_Swap_User( array( 'manage_options' => true ) );
$other = new Jisento_Swap_User( array( 'edit_posts' => true ) );
Capabilities::$heal_users = array( $admin, $other );
$GLOBALS['jisento_test_options']['jisento_plugin_version'] = '';
Capabilities::maybe_heal_on_update();
check( 'plugin update grants jisento_migrate to a manage_options user', $admin->has_cap( 'jisento_migrate' ) && 1 === $admin->granted );
check( 'plugin update does not grant jisento_migrate without manage_options', ! $other->has_cap( 'jisento_migrate' ) && 0 === $other->granted );
check( 'plugin version is recorded after the heal', 'test' === get_option( 'jisento_plugin_version' ) );

$again = new Jisento_Swap_User( array( 'manage_options' => true ) );
Capabilities::$heal_users = array( $again, $other );
Capabilities::heal_administrators();
check( 'activation grants the cap even when the version option already matches', $again->has_cap( 'jisento_migrate' ) );
check( 'a user who already lacks manage_options is still skipped', 0 === $other->granted );
Capabilities::$heal_users = null;

$plugin_src = (string) file_get_contents( JISENTO_PATH . 'includes/Plugin.php' );
check( 'activate() heals administrator caps', false !== strpos( $plugin_src, 'Capabilities::heal_administrators()' ) );
check( 'boot() heals caps on plugin update', false !== strpos( $plugin_src, 'Capabilities::maybe_heal_on_update()' ) );

jisento_test_finish();
