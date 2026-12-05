<?php

declare(strict_types=1);

namespace OCA\FamStock\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Remembers deleted item ids so that offline clients can sync deletions.
 */
class TombstoneMapper {
	public const TABLE = 'famstock_tombstones';

	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function add(int $itemId, int $deletedAt): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)->values([
			'item_id' => $qb->createNamedParameter($itemId, IQueryBuilder::PARAM_INT),
			'deleted_at' => $qb->createNamedParameter($deletedAt, IQueryBuilder::PARAM_INT),
		]);
		$qb->executeStatement();
	}

	/** @return int[] ids of items deleted at or after $since */
	public function findSince(int $since): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('item_id')->from(self::TABLE)
			->where($qb->expr()->gte('deleted_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->orderBy('item_id', 'ASC');
		$result = $qb->executeQuery();
		$ids = [];
		while (($id = $result->fetchOne()) !== false) {
			$ids[] = (int)$id;
		}
		$result->closeCursor();
		return $ids;
	}
}
