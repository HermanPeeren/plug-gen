<?php
/**
 * Template for tmpl/<type>.php, the site output of one field type.
 *
 * The file does two jobs. Its existence registers the field type: FieldsPlugin
 * lists tmpl/ to learn which types the plugin offers. And it renders the value,
 * included from FieldsPlugin::onCustomFieldsPrepareField() with $field, $item,
 * $context and $fieldParams in scope. The output is escaped by default; custom
 * code replaces the default inside the protected region.
 *
 * @var \Yepr\Component\Pluggen\Administrator\Generator\Model\PluginModel $m
 * @var array    $type    name, base, code
 * @var callable $region  protected region, pre-filled
 */

$list = $type['base'] === 'FieldsListPlugin';
$code = $type['code'] !== ''
    ? $type['code']
    : "echo htmlspecialchars((string) \$value, ENT_QUOTES, 'UTF-8');";

echo "<?php\n";
?>

/**
 * @package     <?= str_replace('\\', '.', $m->rootNamespace()) ?>

 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;
<?php if ($list) : ?>

use Joomla\CMS\Language\Text;
<?php endif; ?>

/**
 * Site output of the "<?= $type['name'] ?>" field type.
 *
 * Included by FieldsPlugin::onCustomFieldsPrepareField(), so these are in scope:
 *
<?php if ($list) : ?>
 * @var  \<?= $m->extensionNamespace() ?>\<?= $m->className() ?>  $this         The plugin.
<?php endif; ?>
 * @var  \stdClass                  $field        The field: ->value and ->rawvalue hold the stored value.
 * @var  \stdClass                  $item         The item the field belongs to.
 * @var  string                     $context      Where the item comes from, for example com_content.article.
 * @var  \Joomla\Registry\Registry  $fieldParams  The plugin's parameters merged with the field's own.
 */

$value = $field->value;

if ($value === '' || $value === null || $value === []) {
    return;
}
<?php if ($list) : ?>

// The stored values, shown by the text of their options.
$selected = array_map('strval', (array) $value);
$texts    = [];

foreach ($this->getOptionsFromField($field) as $optionValue => $optionText) {
    if (\in_array((string) $optionValue, $selected, true)) {
        $texts[] = Text::_($optionText);
    }
}

$value = implode(', ', $texts);
<?php else : ?>

if (\is_array($value)) {
    $value = implode(', ', $value);
}
<?php endif; ?>

<?= $region('fields.layout.' . $type['name'], $code, 0) ?>

