<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCP\IL10N;

/**
 * Loans are kept on the item (JSON list, oldest first), so they are synced and
 * protected by the item revision like any other field.
 *
 * A loan: {id, direction: lent|borrowed, person, contact, start, due, returned, notes, by}
 *  - lent:     a family item lent to someone
 *  - borrowed: an object that is not ours; once returned it is no longer in the house
 * At most one loan is in progress (returned = null) at a time.
 */
class LoanService {
	public const DIRECTIONS = ['lent', 'borrowed'];
	private const MAX_LOANS = 100;
	private const TEXT = ['person' => 100, 'contact' => 200, 'notes' => 1000];

	public function __construct(
		private IL10N $l,
	) {
	}

	/**
	 * @param mixed $input loans sent by the client (the whole history)
	 * @param list<array<string,mixed>> $existing loans currently stored
	 * @return list<array<string,mixed>>
	 * @throws ValidationException
	 */
	public function validate(mixed $input, array $existing, string $userId): array {
		if ($input === null || $input === '') {
			return [];
		}
		if (!is_array($input) || !array_is_list($input) || count($input) > self::MAX_LOANS) {
			throw new ValidationException(['loans' => $this->l->t('Invalid loans.')]);
		}
		$authors = [];
		foreach ($existing as $loan) {
			if (isset($loan['id'], $loan['by'])) {
				$authors[(string)$loan['id']] = (string)$loan['by'];
			}
		}

		$clean = [];
		$active = 0;
		$ids = [];
		foreach ($input as $loan) {
			if (!is_array($loan)) {
				throw new ValidationException(['loans' => $this->l->t('Invalid loans.')]);
			}
			$id = is_string($loan['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $loan['id'])
				? $loan['id'] : bin2hex(random_bytes(8));
			if (isset($ids[$id])) {
				$id = bin2hex(random_bytes(8));
			}
			$ids[$id] = true;

			$direction = $loan['direction'] ?? 'lent';
			if (!in_array($direction, self::DIRECTIONS, true)) {
				throw new ValidationException(['loans' => $this->l->t('Unknown loan type.')]);
			}
			$out = ['id' => $id, 'direction' => $direction];
			foreach (self::TEXT as $field => $max) {
				$value = $loan[$field] ?? '';
				if (!is_scalar($value) && $value !== null) {
					throw new ValidationException(['loans' => $this->l->t('Invalid loans.')]);
				}
				$value = trim((string)$value);
				if (mb_strlen($value) > $max) {
					throw new ValidationException(['loans' => $this->l->t('At most %d characters.', [$max])]);
				}
				$out[$field] = $value;
			}
			if ($out['person'] === '') {
				throw new ValidationException(['loans' => $direction === 'lent'
					? $this->l->t('Say who the item is lent to.')
					: $this->l->t('Say who the item is borrowed from.')]);
			}

			$start = $loan['start'] ?? null;
			if (!is_string($start) || !ItemService::isValidDate($start)) {
				throw new ValidationException(['loans' => $this->l->t('Invalid loan date.')]);
			}
			$out['start'] = $start;
			foreach (['due', 'returned'] as $field) {
				$value = $loan[$field] ?? null;
				if ($value === null || $value === '') {
					$out[$field] = null;
				} elseif (!is_string($value) || !ItemService::isValidDate($value) || $value < $start) {
					throw new ValidationException(['loans' => $field === 'due'
						? $this->l->t('The return date must be a valid date after the loan date.')
						: $this->l->t('Invalid return date.')]);
				} else {
					$out[$field] = $value;
				}
			}
			if ($out['returned'] === null) {
				$active++;
			}
			// who recorded the loan (receives the overdue reminder): kept from the server copy
			$out['by'] = $authors[$id] ?? $userId;
			$clean[] = $out;
		}
		if ($active > 1) {
			throw new ValidationException(['loans' => $this->l->t('An item can only be in one loan at a time.')]);
		}
		return $clean;
	}

	/** Loan in progress whose return date is before $today (Y-m-d). */
	public static function isOverdue(?array $loan, string $today): bool {
		return $loan !== null && ($loan['returned'] ?? null) === null
			&& is_string($loan['due'] ?? null) && $loan['due'] < $today;
	}
}
