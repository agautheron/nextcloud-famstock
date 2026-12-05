<?php

declare(strict_types=1);

namespace OCA\FamStock\BackgroundJob;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Db\ItemMapper;
use OCA\FamStock\Service\LoanService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use OCP\IUserManager;
use OCP\Notification\IManager;

/**
 * Sends one Nextcloud notification per overdue loan to the person who
 * recorded it, and removes it once the loan is returned or extended.
 */
class OverdueLoans extends TimedJob {
	private const SENT_KEY = 'overdue_notified';

	public function __construct(
		ITimeFactory $time,
		private ItemMapper $items,
		private IManager $notifications,
		private IConfig $config,
		private IUserManager $users,
	) {
		parent::__construct($time);
		$this->setInterval(6 * 3600);
	}

	/** @param mixed $argument */
	protected function run($argument): void {
		$this->check($this->time->getDateTime()->format('Y-m-d'));
	}

	/** @return int number of notifications sent */
	public function check(string $today): int {
		$decoded = json_decode($this->config->getAppValue(Application::APP_ID, self::SENT_KEY, '{}'), true);
		$sent = is_array($decoded) ? $decoded : [];
		$overdue = [];
		$count = 0;

		foreach ($this->items->findAll() as $item) {
			$loan = $item->getActiveLoan();
			if (!LoanService::isOverdue($loan, $today)) {
				continue;
			}
			/** @var array<string,mixed> $loan */
			$key = $loan['id'] . '@' . $loan['due'];
			$overdue[$key] = $item->getId();
			if (isset($sent[$key])) {
				continue;
			}
			$user = (string)($loan['by'] ?? '') ?: $item->getCreatedBy();
			if ($user === '' || !$this->users->userExists($user)) {
				continue;
			}
			$notification = $this->notifications->createNotification();
			$notification->setApp(Application::APP_ID)
				->setUser($user)
				->setDateTime($this->time->getDateTime())
				->setObject('item', (string)$item->getId())
				->setSubject('loan_overdue', [
					'item' => $item->getName(),
					'person' => (string)$loan['person'],
					'due' => (string)$loan['due'],
					'direction' => (string)$loan['direction'],
				]);
			$this->notifications->notify($notification);
			$count++;
		}

		// loans returned or extended since: their notification is no longer relevant
		foreach ($sent as $key => $itemId) {
			if (!isset($overdue[$key]) && !in_array($itemId, $overdue, true)) {
				$notification = $this->notifications->createNotification();
				$notification->setApp(Application::APP_ID)->setObject('item', (string)$itemId);
				$this->notifications->markProcessed($notification);
			}
		}
		$this->config->setAppValue(Application::APP_ID, self::SENT_KEY, (string)json_encode((object)$overdue));
		return $count;
	}
}
