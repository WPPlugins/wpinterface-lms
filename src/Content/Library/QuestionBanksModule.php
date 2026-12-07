<?php
/**
 * Question banks.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Container\Container;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * The question banks table, its routes and the banks in the builder's boot data.
 */
final class QuestionBanksModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'question-banks';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'question_banks';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register( Container $container ): void {
		$container->set( QuestionBankRepository::class, static fn( Container $c ): QuestionBankRepository => new QuestionBankRepository( $c->get( QuestionRepository::class ) ) );
		$container->set( QuestionBanksController::class, static fn( Container $c ): QuestionBanksController => new QuestionBanksController( $c->get( QuestionBankRepository::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot( Container $container ): void {
		add_filter( 'publms_rest_controllers', static fn( array $controllers ): array => array_merge( $controllers, array( QuestionBanksController::class ) ) );
		add_filter(
			'publms_builder_data',
			static function ( array $data ) use ( $container ): array {
				$data['banks'] = $container->get( QuestionBankRepository::class )->all();
				return $data;
			}
		);
	}
}
