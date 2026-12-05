<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
?>
<div id="app-content">
	<div id="famstock"
		data-api-base="<?php p($_['apiBase']); ?>"
		data-categories-url="<?php p($_['categoriesUrl']); ?>"
		data-item-url-template="<?php p($_['itemUrlTemplate']); ?>"
		data-open-item="<?php p((string)($_['openItem'] ?? '')); ?>"
		data-admin-url="<?php p($_['isAdmin'] ? $_['adminUrl'] : ''); ?>">
		<p class="famstock-loading"><?php p($l->t('Loading…')); ?></p>
	</div>
</div>
