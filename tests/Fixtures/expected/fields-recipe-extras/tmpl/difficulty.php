<?php

/**
 * @package     Acme.Plugin.Fields.RecipeExtras
 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * Site output of the "difficulty" field type.
 *
 * Included by FieldsPlugin::onCustomFieldsPrepareField(), so these are in scope:
 *
 * @var  \Acme\Plugin\Fields\RecipeExtras\Extension\RecipeExtras  $this         The plugin.
 * @var  \stdClass                  $field        The field: ->value and ->rawvalue hold the stored value.
 * @var  \stdClass                  $item         The item the field belongs to.
 * @var  string                     $context      Where the item comes from, for example com_content.article.
 * @var  \Joomla\Registry\Registry  $fieldParams  The plugin's parameters merged with the field's own.
 */

$value = $field->value;

if ($value === '' || $value === null || $value === []) {
    return;
}

// The stored values, shown by the text of their options.
$selected = array_map('strval', (array) $value);
$texts    = [];

foreach ($this->getOptionsFromField($field) as $optionValue => $optionText) {
    if (\in_array((string) $optionValue, $selected, true)) {
        $texts[] = Text::_($optionText);
    }
}

$value = implode(', ', $texts);

// <pluggen id="fields.layout.difficulty">
echo htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
// </pluggen>
