<?php
/**
 * Template for params/<type>.xml, the parameters of one field type.
 *
 * FieldsPlugin loads this file into the field's edit form when the field is of
 * this type. Every value stored here becomes an attribute of the form field,
 * after the plugin-wide setting of the same name, so an empty value - "Use
 * Global" - leaves the plugin setting in force.
 *
 * @var \Yepr\Component\Pluggen\Administrator\Generator\Model\PluginModel $m
 * @var array    $type   name
 * @var string[] $lines  the <field> elements, indented relative to the fieldset
 * @var callable $text   XML text content
 */
?>
<?= '<?xml version="1.0" encoding="UTF-8"?>' ?>

<!-- Parameters of the <?= $text($type['name']) ?> field type. -->
<form>
	<fields name="fieldparams">
		<fieldset name="fieldparams">
<?php foreach ($lines as $line) : ?>
<?= $line === '' ? '' : "\t\t\t" . $line ?>

<?php endforeach; ?>
		</fieldset>
	</fields>
</form>
