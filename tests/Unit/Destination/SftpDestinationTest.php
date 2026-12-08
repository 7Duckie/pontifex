<?php
/**
 * Unit tests for SftpDestination's pure, network-free logic.
 *
 * @package Pontifex\Tests\Unit\Destination
 */

declare(strict_types=1);

namespace Pontifex\Tests\Unit\Destination;

use Mockery;
use phpseclib3\Net\SFTP;
use phpseclib3\Net\SSH2;
use Pontifex\Destination\DestinationException;
use Pontifex\Destination\SftpDestination;
use Pontifex\Tests\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Coverage of {@see SftpDestination::fingerprint_of()} — the host-key
 * fingerprint computation the pinning check compares against — and of
 * {@see SftpDestination::get()}'s temp-then-rename download path.
 *
 * The transport paths need a real SFTP server and are proven by an integration
 * drill, but the fingerprint maths is pure and security-critical (a wrong
 * algorithm here would reject a valid key, or worse), so it is pinned here with
 * a known-answer test independent of the implementation.
 *
 * get()'s own logic — writing to a temporary local path, comparing sizes,
 * renaming into place, and cleaning up on failure — is exercised for real
 * against a fresh fixture directory, with only the network transport
 * (phpseclib's SFTP class) replaced by a Mockery double. The double is
 * injected directly into the private `connection` property via reflection
 * ({@see self::destination_with()}), the same seeding-private-state pattern
 * FileWriterTest uses elsewhere in this suite, so connect() itself is never
 * exercised and no real network attempt is ever made.
 *
 * The SSH algorithm preference list ({@see SftpDestination::preferred_algorithms()})
 * is tested here offline, because it is pure. The refusal message connect()
 * raises when a server shares no algorithm with it needs a real server, and
 * is proven by the SFTP sidecar drill.
 */
final class SftpDestinationTest extends TestCase {

	/**
	 * Absolute path to a fresh, empty fixture directory for the current test.
	 *
	 * @var string
	 */
	private string $fixture_dir;

	/**
	 * Create a fresh fixture directory before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->fixture_dir = sys_get_temp_dir() . '/pontifex-sftp-destination-test-' . bin2hex( random_bytes( 8 ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture setup; WP_Filesystem is not available in PHPUnit context.
		mkdir( $this->fixture_dir, 0o755, true );
	}

	/**
	 * Remove only what the test put in the fixture directory, then the
	 * directory itself — never a path this setUp() did not create.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$leftovers = glob( $this->fixture_dir . '/*' );
		foreach ( false !== $leftovers ? $leftovers : array() as $path ) {
			if ( is_dir( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- Test fixture teardown; best-effort.
				@rmdir( $path );
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- Test fixture teardown; WP_Filesystem is not available in PHPUnit context.
			@unlink( $path );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- Test fixture teardown; best-effort.
		@rmdir( $this->fixture_dir );
		parent::tearDown();
	}

	/**
	 * Invoke the private static fingerprint_of() via reflection.
	 *
	 * @param string $server_key The `<type> <base64>` host key string.
	 * @return string The computed fingerprint.
	 */
	private function fingerprint_of( string $server_key ): string {
		$method = new ReflectionMethod( SftpDestination::class, 'fingerprint_of' );

		return (string) $method->invoke( null, $server_key );
	}

	/**
	 * Invoke the private static preferred_algorithms() via reflection.
	 *
	 * @return array<string, mixed> The preference list phpseclib is given.
	 */
	private function preferred_algorithms(): array {
		$method = new ReflectionMethod( SftpDestination::class, 'preferred_algorithms' );

		return $method->invoke( null );
	}

	/**
	 * Build an SftpDestination with a connection double injected directly.
	 *
	 * The constructor's own connection parameters are never actually used to
	 * connect anywhere — connect() is bypassed entirely by seeding the
	 * private `connection` property with the given double, so every
	 * phpseclib call get() makes goes through it instead of the network.
	 *
	 * @param SFTP $sftp The connection double.
	 * @return SftpDestination
	 */
	private function destination_with( SFTP $sftp ): SftpDestination {
		$destination = new SftpDestination( 'sftp.example.test', 22, 'pontifex', '/backups', '', 'secret', '', true );

		( new ReflectionProperty( SftpDestination::class, 'connection' ) )->setValue( $destination, $sftp );

		return $destination;
	}

	/**
	 * A host key yields the OpenSSH-style SHA-256 fingerprint of its blob.
	 *
	 * The base64 second field decodes to the bytes "pontifex-hostkey-blob";
	 * the expected value is `SHA256:` + unpadded base64 of that blob's SHA-256,
	 * computed offline with openssl, so this pins the algorithm, the encoding,
	 * and the parse without re-using the production code.
	 *
	 * @return void
	 */
	public function test_computes_the_openssh_sha256_fingerprint(): void {
		$server_key = 'ssh-ed25519 cG9udGlmZXgtaG9zdGtleS1ibG9i';
		$expected   = 'SHA256:BVWwjwbAeqxMWpULX1h1ZQk+J2yQ+gyc6cNVoQ4QGIk';

		$this->assertSame( $expected, $this->fingerprint_of( $server_key ) );
	}

	/**
	 * A key string with no space (no base64 field) yields the empty string.
	 *
	 * @return void
	 */
	public function test_returns_empty_for_a_field_less_key(): void {
		$this->assertSame( '', $this->fingerprint_of( 'ssh-ed25519' ) );
	}

	/**
	 * A key whose second field is not valid base64 yields the empty string.
	 *
	 * @return void
	 */
	public function test_returns_empty_for_an_unparseable_blob(): void {
		$this->assertSame( '', $this->fingerprint_of( 'ssh-ed25519 !!!not-base64!!!' ) );
	}

	// -------------------------------------------------------------------
	// preferred_algorithms() — the SSH algorithm policy (ADR 0017, 2026-12-08)
	// -------------------------------------------------------------------

	/**
	 * Nothing built on SHA-1 or MD5 is offered anywhere in the list.
	 *
	 * The oracle is a regular expression written here, independent of the
	 * production constants, so a name missing from those constants would still
	 * be caught. `ssh-rsa` and `ssh-dss` carry no "sha1" in their names, so they
	 * are checked by name as well.
	 *
	 * @return void
	 */
	public function test_preferences_offer_nothing_built_on_sha1_or_md5(): void {
		$preferred = $this->preferred_algorithms();

		$groups = array(
			'kex'                  => $preferred['kex'],
			'hostkey'              => $preferred['hostkey'],
			'client_to_server mac' => $preferred['client_to_server']['mac'],
			'server_to_client mac' => $preferred['server_to_client']['mac'],
		);
		foreach ( $groups as $label => $names ) {
			foreach ( $names as $name ) {
				$this->assertDoesNotMatchRegularExpression( '/sha1|md5/i', $name, sprintf( 'The %s list must not offer "%s".', $label, $name ) );
			}
		}

		$this->assertNotContains( 'ssh-rsa', $preferred['hostkey'] );
		$this->assertNotContains( 'ssh-dss', $preferred['hostkey'] );
	}

	/**
	 * Exactly the refused names are removed from phpseclib's lists, and nothing
	 * else — pinning the approved scope, so nothing beyond SHA-1 and MD5 is
	 * dropped by accident.
	 *
	 * @return void
	 */
	public function test_preferences_remove_exactly_the_refused_names(): void {
		$preferred = $this->preferred_algorithms();

		$removed_kex = array_values( array_diff( SSH2::getSupportedKEXAlgorithms(), $preferred['kex'] ) );
		$removed_key = array_values( array_diff( SSH2::getSupportedHostKeyAlgorithms(), $preferred['hostkey'] ) );
		$removed_mac = array_values( array_diff( SSH2::getSupportedMACAlgorithms(), $preferred['client_to_server']['mac'] ) );

		$expected_kex = array( 'diffie-hellman-group-exchange-sha1', 'diffie-hellman-group1-sha1', 'diffie-hellman-group14-sha1' );
		$expected_key = array( 'ssh-dss', 'ssh-rsa' );
		$expected_mac = array( 'hmac-md5', 'hmac-md5-96', 'hmac-sha1', 'hmac-sha1-96', 'hmac-sha1-etm@openssh.com' );

		sort( $removed_kex );
		sort( $removed_key );
		sort( $removed_mac );
		sort( $expected_kex );
		sort( $expected_key );
		sort( $expected_mac );

		$this->assertSame( $expected_kex, $removed_kex );
		$this->assertSame( $expected_key, $removed_key );
		$this->assertSame( $expected_mac, $removed_mac );
		$this->assertSame( $preferred['client_to_server']['mac'], $preferred['server_to_client']['mac'] );
	}

	/**
	 * The 256-bit ciphers lead, in the stated order, and no cipher is removed:
	 * the sorted list equals everything phpseclib supports, and both
	 * directions are identical.
	 *
	 * @return void
	 */
	public function test_preferences_lead_with_256_bit_ciphers_and_remove_no_cipher(): void {
		$preferred = $this->preferred_algorithms();
		$crypt     = $preferred['client_to_server']['crypt'];

		$this->assertSame(
			array( 'aes256-gcm@openssh.com', 'aes256-ctr', 'chacha20-poly1305@openssh.com' ),
			array_slice( $crypt, 0, 3 )
		);

		$supported = SSH2::getSupportedEncryptionAlgorithms();
		$sorted    = $crypt;
		sort( $sorted );
		sort( $supported );

		$this->assertSame( $supported, $sorted, 'Reordering the ciphers must not drop or add any.' );
		$this->assertSame( $crypt, $preferred['server_to_client']['crypt'] );
	}

	/**
	 * AES-256 leads even on a host where phpseclib would lead with AES-128.
	 *
	 * Restricting phpseclib to its OpenSSL (GCM) engine reproduces a host whose
	 * libsodium cannot do AES-GCM, where phpseclib's own order starts with
	 * `aes128-gcm@openssh.com`. The precondition is asserted first so the test
	 * cannot pass for the wrong reason. The engine is a static, so it is put
	 * back in a finally block.
	 *
	 * @return void
	 */
	public function test_preferences_lead_with_aes256_even_where_phpseclib_leads_with_aes128(): void {
		try {
			SSH2::setCryptoEngine( 'OpenSSL (GCM)' );

			$this->assertSame(
				'aes128-gcm@openssh.com',
				SSH2::getSupportedEncryptionAlgorithms()[0],
				'Precondition: with the OpenSSL (GCM) engine phpseclib should list AES-128-GCM first.'
			);

			$preferred = $this->preferred_algorithms();

			$this->assertSame( 'aes256-gcm@openssh.com', $preferred['client_to_server']['crypt'][0] );
			$this->assertSame( 'aes256-gcm@openssh.com', $preferred['server_to_client']['crypt'][0] );
		} finally {
			SSH2::setCryptoEngine( false );
		}
	}

	/**
	 * The installed phpseclib accepts the list: setPreferredAlgorithms() throws on any name
	 * the installed library does not support, so not throwing proves every name
	 * is real. The SFTP constructor is lazy, so no network is touched.
	 *
	 * @return void
	 */
	public function test_phpseclib_accepts_the_preference_list(): void {
		$sftp = new SFTP( 'sftp.example.test', 22 );

		$sftp->setPreferredAlgorithms( $this->preferred_algorithms() );

		$this->addToAssertionCount( 1 );
	}

	// -------------------------------------------------------------------
	// get() — the temp-then-rename download path (job 13)
	// -------------------------------------------------------------------

	/**
	 * A successful download writes through a temporary local name and
	 * renames it into the final path once verified: the final file holds
	 * the complete content, and nothing remains under the temporary name.
	 *
	 * @return void
	 */
	public function test_get_downloads_via_temp_path_and_renames_into_place_with_no_leftover(): void {
		$content    = 'the complete archive contents';
		$local_path = $this->fixture_dir . '/archive.wpmig';
		$temp_path  = $local_path . '.part';

		$sftp = Mockery::mock( SFTP::class );
		$sftp->shouldReceive( 'get' )
			->once()
			->with( '/backups/archive.wpmig', $temp_path )
			->andReturnUsing(
				function ( string $remote, string $local ) use ( $content ): bool {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test double standing in for phpseclib's real network write.
					file_put_contents( $local, $content );
					return true;
				}
			);
		$sftp->shouldReceive( 'filesize' )
			->once()
			->with( '/backups/archive.wpmig' )
			->andReturn( strlen( $content ) );

		$this->destination_with( $sftp )->get( 'archive.wpmig', $local_path );

		$this->assertFileDoesNotExist( $temp_path, 'No fragment should remain under the temporary name once the rename has succeeded.' );
		$this->assertFileExists( $local_path );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test assertion against the downloaded fixture.
		$this->assertSame( $content, file_get_contents( $local_path ) );
	}

	/**
	 * A download whose reported size does not match the destination's
	 * throws, and the temporary file is removed rather than left as a
	 * fragment an operator might mistake for a usable partial download.
	 *
	 * @return void
	 */
	public function test_get_throws_and_removes_temp_file_on_size_mismatch(): void {
		$local_path = $this->fixture_dir . '/archive.wpmig';
		$temp_path  = $local_path . '.part';

		$sftp = Mockery::mock( SFTP::class );
		$sftp->shouldReceive( 'get' )
			->once()
			->with( '/backups/archive.wpmig', $temp_path )
			->andReturnUsing(
				function ( string $remote, string $local ): bool {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test double simulating a transfer that reported success while actually incomplete.
					file_put_contents( $local, 'only part of the archive' );
					return true;
				}
			);
		$sftp->shouldReceive( 'filesize' )
			->once()
			->with( '/backups/archive.wpmig' )
			->andReturn( 999999 );

		$thrown = null;
		try {
			$this->destination_with( $sftp )->get( 'archive.wpmig', $local_path );
		} catch ( DestinationException $e ) {
			$thrown = $e;
		}

		$this->assertInstanceOf( DestinationException::class, $thrown, 'A size mismatch must be refused, not accepted as a complete download.' );
		$this->assertStringContainsString( 'could not be verified', $thrown->getMessage() );
		$this->assertFileDoesNotExist( $temp_path, 'A mismatched download must not leave its fragment behind under the temporary name.' );
		$this->assertFileDoesNotExist( $local_path, 'A mismatched download must never be promoted to the final name.' );
	}

	/**
	 * A remote size that cannot be read throws, and the temporary file is
	 * removed — failing closed rather than promoting an unverifiable download.
	 *
	 * @return void
	 */
	public function test_get_throws_and_removes_temp_file_when_remote_size_unreadable(): void {
		$local_path = $this->fixture_dir . '/archive.wpmig';
		$temp_path  = $local_path . '.part';

		$sftp = Mockery::mock( SFTP::class );
		$sftp->shouldReceive( 'get' )
			->once()
			->with( '/backups/archive.wpmig', $temp_path )
			->andReturnUsing(
				function ( string $remote, string $local ): bool {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test double simulating a completed transfer whose destination-side size is unreadable.
					file_put_contents( $local, 'downloaded content' );
					return true;
				}
			);
		$sftp->shouldReceive( 'filesize' )
			->once()
			->with( '/backups/archive.wpmig' )
			->andReturn( false );

		$thrown = null;
		try {
			$this->destination_with( $sftp )->get( 'archive.wpmig', $local_path );
		} catch ( DestinationException $e ) {
			$thrown = $e;
		}

		$this->assertInstanceOf( DestinationException::class, $thrown, 'An unreadable remote size must fail closed rather than being treated as a match.' );
		$this->assertStringContainsString( 'could not be read', $thrown->getMessage() );
		$this->assertFileDoesNotExist( $temp_path, 'An unverifiable download must not leave its fragment behind under the temporary name.' );
	}

	/**
	 * A missing remote archive still produces the pre-existing "no archive
	 * named" message, unchanged, and never reaches size verification.
	 *
	 * @return void
	 */
	public function test_get_reports_missing_archive_with_unchanged_wording(): void {
		$local_path = $this->fixture_dir . '/archive.wpmig';
		$temp_path  = $local_path . '.part';

		$sftp = Mockery::mock( SFTP::class );
		$sftp->shouldReceive( 'get' )
			->once()
			->with( '/backups/archive.wpmig', $temp_path )
			->andReturn( false );
		$sftp->shouldNotReceive( 'filesize' );

		$thrown = null;
		try {
			$this->destination_with( $sftp )->get( 'archive.wpmig', $local_path );
		} catch ( DestinationException $e ) {
			$thrown = $e;
		}

		$this->assertInstanceOf( DestinationException::class, $thrown );
		$this->assertSame( 'The SFTP destination has no archive named "archive.wpmig".', $thrown->getMessage() );
		$this->assertFileDoesNotExist( $local_path );
		$this->assertFileDoesNotExist( $temp_path );
	}

	/**
	 * A failed rename reports clearly and does not silently lose the
	 * verified download: the temporary file — already known good — is left
	 * exactly where the message says it is, rather than deleted.
	 *
	 * The rename is made to fail deterministically and portably (no chmod,
	 * which a test run as root would simply bypass — a known trap in this
	 * suite) by pointing the final path at a location that is already an
	 * existing DIRECTORY: a POSIX rename() of a file onto an existing
	 * directory fails and leaves the source untouched, which is exactly the
	 * shape of failure a Windows "target already exists" rename produces
	 * too (the case this method's docblock calls out by name).
	 *
	 * @return void
	 */
	public function test_get_reports_a_failed_rename_without_losing_the_verified_download(): void {
		$content    = 'the complete archive contents';
		$local_path = $this->fixture_dir . '/archive.wpmig';
		$temp_path  = $local_path . '.part';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture setup: an existing directory at the final path is what forces rename() to fail.
		mkdir( $local_path, 0o755 );

		$sftp = Mockery::mock( SFTP::class );
		$sftp->shouldReceive( 'get' )
			->once()
			->with( '/backups/archive.wpmig', $temp_path )
			->andReturnUsing(
				function ( string $remote, string $local ) use ( $content ): bool {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test double standing in for phpseclib's real network write.
					file_put_contents( $local, $content );
					return true;
				}
			);
		$sftp->shouldReceive( 'filesize' )
			->once()
			->with( '/backups/archive.wpmig' )
			->andReturn( strlen( $content ) );

		$thrown = null;
		try {
			$this->destination_with( $sftp )->get( 'archive.wpmig', $local_path );
		} catch ( DestinationException $e ) {
			$thrown = $e;
		}

		$this->assertInstanceOf( DestinationException::class, $thrown, 'A rename onto an existing directory must be reported, not left as a raw filesystem warning.' );
		$this->assertStringContainsString( 'has not been lost', $thrown->getMessage() );
		$this->assertStringContainsString( $temp_path, $thrown->getMessage(), 'The message must name where the verified download actually is.' );
		$this->assertFileExists( $temp_path, 'The verified download must survive a failed rename, not be deleted.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test assertion against the surviving fixture.
		$this->assertSame( $content, file_get_contents( $temp_path ) );

		// Cleanup of both the surviving temp file and the directory standing
		// in the final path is left to tearDown(), which already handles
		// both shapes found directly inside the fixture directory it created.
	}
}
