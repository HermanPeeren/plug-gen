<?php

/**
 * @package     Acme.Plugin.Fields.Time
 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Acme\Plugin\Fields\Time\Extension;

use Joomla\Component\Fields\Administrator\Plugin\FieldsPlugin;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Fields plugin offering the field type "time" to custom fields.
 *
 * FieldsPlugin finds a field type by its layout in tmpl/, loads its parameters
 * from params/ and builds the form field from the field type's name.
 */
final class Time extends FieldsPlugin implements SubscriberInterface
{
}
