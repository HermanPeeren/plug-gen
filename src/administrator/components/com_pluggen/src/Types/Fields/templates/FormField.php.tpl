<?php
/**
 * Template for src/Field/<Type>Field.php, a form field of the plugin's own.
 *
 * The plugin points the field's <field> node at this namespace with
 * addfieldprefix, and Form then finds <prefix>\<Type>Field for the type name.
 * Everything set on the node - the plugin's parameters merged with the field's
 * own - is readable as $this->element['<name>'] here.
 *
 * @var \Yepr\Component\Pluggen\Administrator\Generator\Model\PluginModel $m
 * @var array    $type    name, fieldClass, inputCode
 * @var callable $str     PHP string literal
 * @var callable $id      validated PHP identifier
 * @var callable $region  protected region, pre-filled
 */

$default = <<<'PHP'
$value = \is_array($this->value) ? implode(',', $this->value) : (string) $this->value;

return '<input type="text" class="form-control"'
    . ' name="' . htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8') . '"'
    . ' id="' . htmlspecialchars($this->id, ENT_QUOTES, 'UTF-8') . '"'
    . ' value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"'
    . ($this->required ? ' required' : '')
    . '>';
PHP;

$code = $type['inputCode'] !== '' ? $type['inputCode'] : $default;

echo "<?php\n";
?>

/**
 * @package     <?= str_replace('\\', '.', $m->rootNamespace()) ?>

 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace <?= $m->rootNamespace() ?>\Field;

use Joomla\CMS\Form\FormField;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The form field of the "<?= $type['name'] ?>" field type: what an editor fills in.
 */
final class <?= $id($type['fieldClass']) ?> extends FormField
{
    /**
     * The form field type.
     *
     * @var string
     */
    protected $type = <?= $str(ucfirst($type['name'])) ?>;

    /**
     * The markup of the input.
     *
     * @return string
     */
    protected function getInput()
    {
<?= $region('fields.input.' . $type['name'], $code, 2) ?>

    }
}
