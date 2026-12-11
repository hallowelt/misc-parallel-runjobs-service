<?php

namespace BlueSpice\Service\ParallelRunJobs;

use BlueSpice\Service\ParallelRunJobs\Database\ManagementDatabaseFactory;
use InvalidArgumentException;

class Config {

	/** @var string */
	public $path;
	/** @var string */
	public $type;
	/** @var string */
	public string $queue;
	/** @var array|null */
	public ?array $connection;
	/** @var array|null */
	public ?array $redisConnection;
	/** @var array|null */
	public ?array $redisMaintenance;
	/** @var array */
	public $jobConfig;
	/** @var array */
	public $farmConfig;
	/** @var array */
	public $environment;
	/** @var string */
	public string $logLevel;

	/**
	 * @param array $values
	 * @return static
	 */
	public static function newFromValues( mixed $values ): static {
		$environment = $values['environment'] ?? [];
		$wiki = $values['wiki'] ?? [];
		$envLogLevel = trim( (string)getenv( 'PARALLEL_RUNJOBS_SERVICE_LOGLEVEL' ) );
		$logLevel = static::normalizeLogLevel(
			$envLogLevel !== '' ? $envLogLevel : ( $values['loglevel'] ?? 'NOTICE' )
		);

		$jobs = $values['runjobs'] ?? [];
		$farm = $values['farm'] ?? [];
		$farm['maxparallel'] = (int)( $farm['maxparallel'] ?? 10 );

		static::assertRequiredValues( [ 'path' ], $wiki );
		$queue = $values['queue'] ?? 'database';
		$connection = null;
		$redisConnection = null;
		$redisMaintenance = null;
		if ( $wiki['type'] === 'farm' ) {
			$dbConfig = $values['database'] ?? [];
			static::assertRequiredValues( [ 'dbname', 'dbuser', 'dbpassword' ], $dbConfig );
			$dbType = static::normalizeDbType( $dbConfig['dbtype'] ?? 'mysql' );
			$connection = [
				'dbtype' => $dbType,
				'dbserver' => $dbConfig['dbserver'] ?? 'localhost',
				'dbname' => $dbConfig['dbname'],
				'dbuser' => $dbConfig['dbuser'],
				'dbpassword' => $dbConfig['dbpassword'],
				'dbprefix' => $dbConfig['dbprefix'] ?? '',
				'dbport' => (int)( $dbConfig['dbport'] ?? ManagementDatabaseFactory::DEFAULT_PORTS[$dbType] ),
				// PostgreSQL only, same as MediaWiki's `$wgDBmwschema`
				'dbschema' => $dbConfig['dbschema'] ?? 'mediawiki',
			];
			if ( $queue === 'redis' ) {
				$redisConfig = $values['redis'] ?? [];
				static::assertRequiredValues( [ 'host', 'port' ], $redisConfig );
				$redisConnection = [
					'host' => $redisConfig['host'],
					'port' => (int)( $redisConfig['port'] ),
					'password' => $redisConfig['password'] ?? null,
					'database' => (int)( $redisConfig['database'] ?? 0 ),
				];
				// Must match `claimTTL` and `maxTries` of `$wgJobTypeConf` of the wiki
				$redisMaintenance = [
					'interval' => (int)( $redisConfig['maintenance-interval'] ?? 60 ),
					'claimttl' => (int)( $redisConfig['claimttl'] ?? 3600 ),
					'maxtries' => (int)( $redisConfig['maxtries'] ?? 3 ),
					'pruneage' => (int)( $redisConfig['pruneage'] ?? 7 * 86400 ),
				];
			} elseif ( $queue !== 'database' ) {
				throw new InvalidArgumentException( "Unsupported queue type: $queue" );
			}
		}

		$jobs = [
			'maxtime' => (int)( $jobs['maxtime'] ?? 30 ),
			'maxjobs' => (int)( $jobs['maxjobs'] ?? 100 ),
			'cooldown' => (int)( $jobs['cooldown'] ?? 1 ),
		];
		$environment = [
			'php' => $environment['php'] ?? '/usr/bin/php',
		];

		return new static(
			$wiki['path'],
			$wiki['type'] ?? 'standalone',
			$queue,
			$connection,
			$redisConnection,
			$jobs,
			$farm,
			$environment,
			$logLevel,
			$redisMaintenance
		);
	}

	/**
	 * Accepts the PSR-3 level names case-insensitively, and `warn` (as in `WIKI_LOG_LEVEL`)
	 *
	 * @param string $logLevel
	 * @return string
	 */
	protected static function normalizeLogLevel( string $logLevel ): string {
		$logLevel = strtoupper( trim( $logLevel ) );
		if ( $logLevel === 'WARN' ) {
			$logLevel = 'WARNING';
		}
		$valid = [ 'DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY' ];
		if ( !in_array( $logLevel, $valid ) ) {
			throw new InvalidArgumentException(
				"Invalid log level: $logLevel, must be one of " . implode( ', ', $valid ) . ' or WARN'
			);
		}
		return $logLevel;
	}

	/**
	 * Accepts MediaWiki's `$wgDBtype` values and `pgsql`/`postgresql` as alias for `postgres`
	 *
	 * @param string $dbType
	 * @return string
	 */
	protected static function normalizeDbType( string $dbType ): string {
		$dbType = strtolower( trim( $dbType ) );
		if ( in_array( $dbType, [ 'pgsql', 'postgresql' ] ) ) {
			$dbType = 'postgres';
		}
		if ( !isset( ManagementDatabaseFactory::TYPES[$dbType] ) ) {
			throw new InvalidArgumentException(
				"Invalid database type: $dbType, must be one of "
					. implode( ', ', array_keys( ManagementDatabaseFactory::TYPES ) )
			);
		}
		return $dbType;
	}

	/**
	 * @param array $fields
	 * @param array $data
	 * @return void
	 */
	private static function assertRequiredValues( array $fields, array $data ) {
		foreach ( $fields as $field ) {
			if ( !isset( $data[$field] ) ) {
				throw new InvalidArgumentException( "Missing required field: $field" );
			}
		}
	}

	/**
	 * @param string $path
	 * @param string $type
	 * @param string $queue
	 * @param array|null $connection
	 * @param array|null $redisConnection
	 * @param array $jobConfig
	 * @param array $farmConfig
	 * @param array $environment
	 * @param string $logLevel
	 * @param array|null $redisMaintenance
	 */
	public function __construct(
		string $path, string $type, string $queue, ?array $connection, ?array $redisConnection,
		array $jobConfig, array $farmConfig, array $environment, string $logLevel = 'NOTICE',
		?array $redisMaintenance = null
	) {
		$this->path = $path;
		$this->type = $type;
		$this->queue = $queue;
		$this->connection = $connection;
		$this->redisConnection = $redisConnection;
		$this->jobConfig = $jobConfig;
		$this->farmConfig = $farmConfig;
		$this->environment = $environment;
		$this->logLevel = $logLevel;
		$this->redisMaintenance = $redisMaintenance;
	}

	/**
	 * @return string
	 */
	public function getLogLevel(): string {
		return $this->logLevel;
	}

	/**
	 * @return string
	 */
	public function getPath(): string {
		return $this->path;
	}

	/**
	 * @return bool
	 */
	public function isFarmingEnvironment(): bool {
		return $this->type === 'farm';
	}

	/**
	 * @return string
	 */
	public function getType(): string {
		return $this->type;
	}

	/**
	 * @return string
	 */
	public function getQueue(): string {
		return $this->queue;
	}

	/**
	 * @return array|null
	 */
	public function getConnection(): ?array {
		return $this->connection;
	}

	/**
	 * @return array|null
	 */
	public function getRedisConnection(): ?array {
		return $this->redisConnection;
	}

	/**
	 * @return array|null
	 */
	public function getRedisMaintenanceConfig(): ?array {
		return $this->redisMaintenance;
	}

	/**
	 * @return array
	 */
	public function getJobConfig(): array {
		return $this->jobConfig;
	}

	/**
	 * @return array
	 */
	public function getFarmConfig(): array {
		return $this->isFarmingEnvironment() ? $this->farmConfig : [];
	}

	public function getEnvironment(): array {
		return $this->environment;
	}

	/**
	 * @return string
	 */
	public function getPhpPath(): string {
		return $this->environment['php'];
	}

	/**
	 * @return string
	 */
	public function getRunJobsPath(): string {
		return rtrim( $this->path, '/' ) . '/maintenance/runJobs.php';
	}
}
