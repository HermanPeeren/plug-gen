<?php

/**
 * @package     Acme.Plugin.Fields.RecipeExtras
 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

/**
 * Site output of the "rating" field type.
 *
 * Included by FieldsPlugin::onCustomFieldsPrepareField(), so these are in scope:
 *
 * @var  \stdClass                  $field        The field: ->value and ->rawvalue hold the stored value.
 * @var  \stdClass                  $item         The item the field belongs to.
 * @var  string                     $context      Where the item comes from, for example com_content.article.
 * @var  \Joomla\Registry\Registry  $fieldParams  The plugin's parameters merged with the field's own.
 */

$value = $field->value;

if ($value === '' || $value === null || $value === []) {
    return;
}

if (\is_array($value)) {
    $value = implode(', ', $value);
}

// <pluggen id="fields.layout.rating">
$stars = max(0, min(5, (int) $value));

echo '<span class="recipe-rating" aria-label="' . $stars . ' / 5">'
    . str_repeat('&#9733;', $stars) . str_repeat('&#9734;', 5 - $stars)
    . '</span>';
// </pluggen>
