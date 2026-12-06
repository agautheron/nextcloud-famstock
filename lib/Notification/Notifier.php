<?php

declare(strict_types=1);

namespace OCA\FamStock\Notification;

use DateTime;
use OCA\FamStock\AppInfo\Application;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;

/** Renders the "loan overdue" notifications sent by OverdueLoans. */
class Notifier implements INotifier {
	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $url,
	) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('Stock');
	}

	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID || $notification->getSubject() !== 'loan_overdue') {
			$unknown = 'OCP\Notification\UnknownNotificationException'; // Nextcloud 30+
			/** @psalm-suppress TypeDoesNotContainType the class only exists on Nextcloud 30+ */
			$exception = class_exists($unknown) ? (new \ReflectionClass($unknown))->newInstance() : null;
			if ($exception instanceof \Exception) {
				throw $exception;
			}
			throw new \InvalidArgumentException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$p = $notification->getSubjectParameters();
		$name = (string)($p['item'] ?? '');
		$person = (string)($p['person'] ?? '');
		$due = (string)($p['due'] ?? '');
		$dueText = $due;
		try {
			$dueText = (string)$l->l('date', new DateTime($due));
		} catch (\Exception) {
		}
		$notification->setParsedSubject(($p['direction'] ?? 'lent') === 'borrowed'
			? $l->t('Give "%1$s" back to %2$s: it was due on %3$s.', [$name, $person, $dueText])
			: $l->t('"%1$s" lent to %2$s should have been returned on %3$s.', [$name, $person, $dueText]));
		$notification->setLink($this->url->linkToRouteAbsolute('famstock.page.item', ['id' => $notification->getObjectId()]));
		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}
}
