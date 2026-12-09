<?php

/**
 * @package     Acme.Plugin.Fields.RecipeExtras
 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Acme\Plugin\Fields\RecipeExtras\Extension;

use Joomla\CMS\Form\Form;
use Joomla\Component\Fields\Administrator\Plugin\FieldsListPlugin;
use Joomla\Component\Fields\Administrator\Plugin\FieldsPlugin;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Fields plugin offering the field types "difficulty", "rating" to custom fields.
 *
 * FieldsListPlugin finds a field type by its layout in tmpl/, loads its parameters
 * from params/ and builds the form field from the field type's name.
 */
final class RecipeExtras extends FieldsListPlugin implements SubscriberInterface
{
    /**
     * The field types building on FieldsListPlugin; the others build on FieldsPlugin.
     *
     * @var string[]
     */
    private const LIST_TYPES = ['difficulty'];

    // <pluggen id="fields.class.members">
    /**
     * The most stars a rating can show.
     *
     * @var integer
     */
    public const MAX_STARS = 5;
    // </pluggen>

    /**
     * Build the form field of a custom field of one of this plugin's types.
     *
     * The parent appends a <field> node whose type is the field type's name and
     * whose attributes are the plugin's parameters merged with the field's own.
     * What follows changes which form field renders it.
     *
     * @param   \stdClass    $field   The field.
     * @param   \DOMElement  $parent  The field node parent.
     * @param   Form         $form    The form.
     *
     * @return  ?\DOMElement
     */
    public function onCustomFieldsPrepareDom($field, \DOMElement $parent, Form $form)
    {
        // FieldsListPlugin adds <option>s and validate="options", which only
        // suits the list types: the others skip it and go to FieldsPlugin.
        $fieldNode = \in_array($field->type, self::LIST_TYPES, true)
            ? parent::onCustomFieldsPrepareDom($field, $parent, $form)
            : FieldsPlugin::onCustomFieldsPrepareDom($field, $parent, $form);

        if (!$fieldNode) {
            return $fieldNode;
        }

        if ($field->type === 'difficulty') {
            $fieldNode->setAttribute('type', 'radio');
        }

        if ($field->type === 'rating') {
            // Rendered by src/Field/RatingField.php: Form looks for
            // <prefix>\<Type>Field in every prefix the form names.
            $fieldNode->setAttribute('addfieldprefix', 'Acme\\Plugin\\Fields\\RecipeExtras\\Field');
        }

        return $fieldNode;
    }
}
