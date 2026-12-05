<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
?>
<div id="famstock-admin" class="section"
	data-admin-base="<?php p($_['adminBase']); ?>"
	data-group-url="<?php p($_['groupUrl']); ?>">
	<h2><?php p($l->t('FamStock')); ?></h2>

	<h3><?php p($l->t('Who can use the inventory')); ?></h3>
	<p class="settings-hint"><?php p($l->t('The inventory is shared: everyone allowed sees and edits the same items. Administrators always have access.')); ?></p>
	<p>
		<label for="famstock-group"><?php p($l->t('Allowed group')); ?></label>
		<select id="famstock-group">
			<option value=""><?php p($l->t('All users')); ?></option>
			<?php foreach ($_['groups'] as $group): ?>
				<option value="<?php p($group['id']); ?>" <?php if ($group['id'] === $_['allowedGroup']) {
					p('selected');
				} ?>><?php p($group['name']); ?></option>
			<?php endforeach; ?>
		</select>
		<span id="famstock-group-status" class="famstock-admin-status" aria-live="polite"></span>
	</p>

	<h3><?php p($l->t('Categories')); ?></h3>
	<p class="settings-hint"><?php p($l->t('The size label is shown when editing an item of the category (e.g. "EU size" for shoes). A category can only be deleted once it is empty.')); ?></p>
	<div id="famstock-categories"><p><?php p($l->t('Loading…')); ?></p></div>
</div>
