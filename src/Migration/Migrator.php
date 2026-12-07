<?php
/**
 * The migration job.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration;

use PublicLMS\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Runs a migration from one Source in the background: a few courses per WP-Cron batch, with the
 * job's state in one option so the Tools screen can show progress and the job survives a closed
 * browser. A batch holds a short lock so two never run at once. When cron is late, asking for the
 * status runs a batch itself. Running it again later only brings what is new (see Importer).
 *
 * A preview (R9) walks the same courses in the same order, one at a time, as a dry run: it counts
 * what a migration would bring and what it would skip, and writes nothing but its own report, a
 * transient the Tools screen reads. It runs in steps of a few seconds that the caller repeats,
 * so a large site never has to be read in one request or held in memory at once.
 */
final class Migrator {

	public const OPTION       = 'publms_migration';
	public const HOOK         = 'publms_migration_batch';
	public const PREVIEW      = 'publms_migration_preview';
	private const LOCK        = 'publms_migration_lock';
	private const PREVIEW_TTL = DAY_IN_SECONDS;

	/**
	 * The most warnings kept.
	 */
	private const MAX_WARNINGS = 200;

	/**
	 * Counts a job or a preview adds up, course by course.
	 */
	private const COUNTS = array( 'sections', 'items', 'lessons', 'quizzes', 'assignments', 'questions', 'students', 'enrollments', 'progress', 'reviews' );

	/**
	 * A job that has not run. `unlisted` counts warnings past the most kept.
	 */
	private const DEFAULTS = array(
		'source'      => '',
		'label'       => '',
		'status'      => 'idle',
		'offset'      => 0,
		'total'       => 0,
		'courses'     => 0,
		'created'     => 0,
		'sections'    => 0,
		'items'       => 0,
		'lessons'     => 0,
		'quizzes'     => 0,
		'assignments' => 0,
		'questions'   => 0,
		'students'    => 0,
		'enrollments' => 0,
		'progress'    => 0,
		'reviews'     => 0,
		'warnings'    => array(),
		'unlisted'    => 0,
		'started'     => '',
		'finished'    => '',
		'user'        => 0,
		'dry_run'     => false,
	);

	/**
	 * Sources by id.
	 *
	 * @var array<string, Source>|null
	 */
	private ?array $sources = null;

	/**
	 * Constructor.
	 *
	 * @param Importer                 $importer Importer.
	 * @param \Closure(): list<Source> $factory  The sources.
	 */
	public function __construct(
		private readonly Importer $importer,
		private readonly \Closure $factory
	) {
	}

	/**
	 * The sources, keyed by id, after the publms_migration_sources filter.
	 *
	 * @return array<string, Source>
	 */
	public function sources(): array {
		if ( null === $this->sources ) {
			$this->sources = array();
			/**
			 * Filters the plugins the migration tool can read.
			 *
			 * @param list<Source> $sources Sources.
			 */
			foreach ( (array) apply_filters( 'publms_migration_sources', ( $this->factory )() ) as $source ) {
				if ( $source instanceof Source ) {
					$this->sources[ $source->id() ] = $source;
				}
			}
		}
		return $this->sources;
	}

	/**
	 * Sources this site holds courses for.
	 *
	 * @return list<array{id: string, label: string, courses: int}>
	 */
	public function detected(): array {
		$out = array();
		foreach ( $this->sources() as $source ) {
			if ( $source->detected() ) {
				$out[] = array(
					'id'      => $source->id(),
					'label'   => $source->label(),
					'courses' => $source->count(),
				);
			}
		}
		return $out;
	}

	/**
	 * The job's state.
	 *
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$state = get_option( self::OPTION, array() );
		return ( is_array( $state ) ? $state : array() ) + self::DEFAULTS;
	}

	/**
	 * Start a migration.
	 *
	 * @param string $id Source id.
	 * @return array<string, mixed>|\WP_Error The new state.
	 */
	public function start( string $id ) {
		$source = $this->detected_source( $id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		if ( 'running' === $this->status()['status'] ) {
			return new \WP_Error( 'publms_migration_running', __( 'A migration is already running. Wait for it to finish or stop it first.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		$state = array(
			'source'  => $source->id(),
			'label'   => $source->label(),
			'status'  => 'running',
			'total'   => $source->count(),
			'started' => gmdate( 'Y-m-d H:i:s' ),
			'user'    => get_current_user_id(),
		);
		update_option( self::OPTION, $state + self::DEFAULTS, false );
		// Once courses start coming over, an earlier preview no longer describes what is left.
		delete_transient( self::PREVIEW );
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time(), self::HOOK );
		return $this->status();
	}

	/**
	 * The last preview, or null when there is none.
	 *
	 * @return array<string, mixed>|null
	 */
	public function last_preview(): ?array {
		$state = get_transient( self::PREVIEW );
		return is_array( $state ) ? $state + self::DEFAULTS : null;
	}

	/**
	 * Preview a migration (a dry run): read and map courses for up to $budget seconds and count
	 * what would come over, writing nothing. Call it again until the status is no longer
	 * "running"; each call carries on from the last. $restart starts again from the first course.
	 *
	 * @param string $id      Source id.
	 * @param bool   $restart Start from the first course.
	 * @param float  $budget  Seconds to spend; at least one course is read.
	 * @return array<string, mixed>|\WP_Error The preview so far.
	 */
	public function preview( string $id, bool $restart = false, float $budget = 8.0 ) {
		$source = $this->detected_source( $id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$state = $this->last_preview();
		if ( $restart || null === $state || $source->id() !== $state['source'] || ! in_array( $state['status'], array( 'running', 'done' ), true ) ) {
			$state = array(
				'source'  => $source->id(),
				'label'   => $source->label(),
				'status'  => 'running',
				'total'   => $source->count(),
				'started' => gmdate( 'Y-m-d H:i:s' ),
				'user'    => get_current_user_id(),
				'dry_run' => true,
			) + self::DEFAULTS;
		}
		if ( 'running' !== $state['status'] ) {
			return $state;
		}
		// Two screens stepping the same preview would count courses twice.
		if ( ! add_option( self::LOCK . '_preview', time(), '', false ) ) {
			if ( (int) get_option( self::LOCK . '_preview' ) > time() - 60 ) {
				return $state;
			}
			update_option( self::LOCK . '_preview', time(), false );
		}
		try {
			$started = microtime( true );
			do {
				$ids = $source->course_ids( (int) $state['offset'], 1 );
				if ( array() === $ids ) {
					break;
				}
				$state = $this->add( $state, $this->importer->course( $source, $ids[0], true ) );
			} while ( microtime( true ) - $started < $budget );
			if ( array() === $ids || $state['offset'] >= $state['total'] ) {
				$state['status']   = 'done';
				$state['finished'] = gmdate( 'Y-m-d H:i:s' );
			}
			set_transient( self::PREVIEW, $state, self::PREVIEW_TTL );
		} finally {
			delete_option( self::LOCK . '_preview' );
		}
		return $state;
	}

	/**
	 * A source this site holds courses for.
	 *
	 * @param string $id Source id.
	 * @return Source|\WP_Error
	 */
	private function detected_source( string $id ) {
		$source = $this->sources()[ $id ] ?? null;
		if ( null === $source || ! $source->detected() ) {
			return new \WP_Error( 'publms_migration_source', __( 'There are no courses to bring over from that plugin.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		return $source;
	}

	/**
	 * Add one course's result to a job's or a preview's state.
	 *
	 * @param array<string, mixed> $state  State.
	 * @param array<string, mixed> $result Importer::course().
	 * @return array<string, mixed>
	 */
	private function add( array $state, array $result ): array {
		$state['offset']   = (int) $state['offset'] + 1;
		$state['courses']  = (int) $state['courses'] + ( (int) $result['course'] > 0 || ! empty( $result['created'] ) ? 1 : 0 );
		$state['created']  = (int) $state['created'] + ( empty( $result['created'] ) ? 0 : 1 );
		$state['warnings'] = (array) $state['warnings'];
		foreach ( self::COUNTS as $key ) {
			$state[ $key ] = (int) ( $state[ $key ] ?? 0 ) + (int) ( $result[ $key ] ?? 0 );
		}
		$title = (string) ( $result['title'] ?? '' );
		foreach ( (array) $result['warnings'] as $warning ) {
			if ( count( $state['warnings'] ) < self::MAX_WARNINGS ) {
				$state['warnings'][] = '' !== $title ? $title . ': ' . $warning : (string) $warning;
			} else {
				$state['unlisted'] = (int) ( $state['unlisted'] ?? 0 ) + 1;
			}
		}
		return $state;
	}

	/**
	 * Stop the running migration. What was brought over stays.
	 *
	 * @return array<string, mixed>
	 */
	public function cancel(): array {
		wp_clear_scheduled_hook( self::HOOK );
		$state = $this->status();
		if ( 'running' === $state['status'] ) {
			$state['status']   = 'cancelled';
			$state['finished'] = gmdate( 'Y-m-d H:i:s' );
			update_option( self::OPTION, $state, false );
		}
		return $state;
	}

	/**
	 * Run one batch: courses until the time budget is spent. Schedules the next batch, or marks
	 * the job done.
	 *
	 * @param float $budget Seconds to spend.
	 * @param bool  $chain  Whether to schedule the next batch.
	 * @return array<string, mixed> The state after the batch.
	 */
	public function batch( float $budget = 20.0, bool $chain = true ): array {
		$state  = $this->status();
		$source = $this->sources()[ (string) $state['source'] ] ?? null;
		if ( 'running' !== $state['status'] || null === $source ) {
			return $state;
		}
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( (int) get_option( self::LOCK ) > time() - 120 ) {
				return $state;
			}
			update_option( self::LOCK, time(), false );
		}
		// Batches run in WP-Cron with nobody signed in, where WordPress filters post HTML as for
		// a visitor and would drop the embeds lessons rely on. Run as the manager who started
		// the job, as long as they still manage the LMS, so a batch does what their browser
		// request would have done.
		$previous = get_current_user_id();
		$owner    = (int) $state['user'];
		if ( $owner > 0 && $owner !== $previous && user_can( $owner, Capabilities::MANAGE_LMS ) ) {
			wp_set_current_user( $owner );
		}
		try {
			$started = microtime( true );
			do {
				$ids = $source->course_ids( (int) $state['offset'], 1 );
				if ( array() === $ids ) {
					$state['status']   = 'done';
					$state['finished'] = gmdate( 'Y-m-d H:i:s' );
					break;
				}
				$state = $this->add( $state, $this->importer->course( $source, $ids[0] ) );
				// Someone may have stopped the job meanwhile.
				$saved = get_option( self::OPTION, array() );
				if ( is_array( $saved ) && 'running' !== ( $saved['status'] ?? '' ) ) {
					return $this->status();
				}
				update_option( self::OPTION, $state, false );
			} while ( microtime( true ) - $started < $budget );
			if ( 'done' !== $state['status'] && $state['offset'] >= $source->count() ) {
				$state['status']   = 'done';
				$state['finished'] = gmdate( 'Y-m-d H:i:s' );
			}
			update_option( self::OPTION, $state, false );
			if ( 'done' === $state['status'] ) {
				/**
				 * Fires when a migration has brought every course over.
				 *
				 * @param array<string, mixed> $state The job's report.
				 */
				do_action( 'publms_migration_done', $state );
			} elseif ( $chain && ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( time(), self::HOOK );
			}
		} finally {
			delete_option( self::LOCK );
			if ( get_current_user_id() !== $previous ) {
				wp_set_current_user( $previous );
			}
		}//end try
		return $state;
	}

	/**
	 * The status, after running a batch here when the scheduled one is late (cron disabled or a
	 * quiet site).
	 *
	 * @return array<string, mixed>
	 */
	public function poll(): array {
		$state = $this->status();
		$next  = wp_next_scheduled( self::HOOK );
		if ( 'running' === $state['status'] && ( false === $next || $next < time() - 15 ) ) {
			$state = $this->batch( 8.0 );
		}
		return $state;
	}
}
