<?php

declare(strict_types=1);

namespace OCA\FamStock\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Category>
 */
class CategoryMapper extends QBMapper {
	public const TABLE = 'famstock_categories';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Category::class);
	}

	/** @return Category[] */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->orderBy('sort_order', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/** @throws DoesNotExistException */
	public function find(int $id): Category {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	public function maxSortOrder(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('sort_order'))->from(self::TABLE);
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return (int)$max;
	}
}
