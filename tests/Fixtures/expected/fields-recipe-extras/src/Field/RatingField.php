<?php

/**
 * @package     Acme.Plugin.Fields.RecipeExtras
 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Acme\Plugin\Fields\RecipeExtras\Field;

use Joomla\CMS\Form\FormField;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The form field of the "rating" field type: what an editor fills in.
 */
final class RatingField extends FormField
{
    /**
     * The form field type.
     *
     * @var string
     */
    protected $type = 'Rating';

    /**
     * The markup of the input.
     *
     * @return string
     */
    protected function getInput()
    {
        // <pluggen id="fields.input.rating">
        $value = \is_array($this->value) ? implode(',', $this->value) : (string) $this->value;

        return '<input type="text" class="form-control"'
            . ' name="' . htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8') . '"'
            . ' id="' . htmlspecialchars($this->id, ENT_QUOTES, 'UTF-8') . '"'
            . ' value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"'
            . ($this->required ? ' required' : '')
            . '>';
        // </pluggen>
    }
}
