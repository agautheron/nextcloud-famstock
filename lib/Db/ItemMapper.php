<?php

declare(strict_types=1);

namespace OCA\FamStock\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Item>
 */
class ItemMapper extends QBMapper {
	public const TABLE = 'famstock_items';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Item::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Item {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * Items created or modified at or after $since (unix time).
	 *
	 * @return Item[]
	 */
	public function findUpdatedSince(int $since): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->gte('updated_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function countByCategory(string $category): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*'))->from(self::TABLE)
			->where($qb->expr()->eq('category', $qb->createNamedParameter($category)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * @return Item[]
	 */
	public function findAll(?string $category = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE);
		if ($category !== null) {
			$qb->where($qb->expr()->eq('category', $qb->createNamedParameter($category)));
		}
		$qb->orderBy('category', 'ASC')
			->addOrderBy('owner', 'ASC')
			->addOrderBy('name', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}
}
