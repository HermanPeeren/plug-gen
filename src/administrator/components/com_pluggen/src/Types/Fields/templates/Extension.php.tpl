<?php
/**
 * Template for a fields plugin.
 *
 * Most fields plugins have an empty class: FieldsPlugin finds the field types
 * by their layouts in tmpl/ and builds the form field from their names. The
 * override of onCustomFieldsPrepareDom() is generated only when a field type is
 * rendered by another form field than its name says, has a form field of its
 * own, or when list types and other types share this one class.
 *
 * @var \Yepr\Component\Pluggen\Administrator\Generator\Model\PluginModel $m
 * @var array    $types      each with name, base, formType, own, fieldClass
 * @var string[] $listTypes  names of the types building on FieldsListPlugin
 * @var bool     $mixed      whether list types and other types share the class
 * @var callable $str        PHP string literal
 * @var callable $id         validated PHP identifier
 * @var callable $region     protected region, pre-filled
 * @var callable $slot       raw code stored for a plugin-wide slot
 */

$base       = $listTypes !== [] ? 'FieldsListPlugin' : 'FieldsPlugin';
$traits     = [];
$interfaces = ['SubscriberInterface'];
$uses       = [
    'Joomla\\Component\\Fields\\Administrator\\Plugin\\' . $base,
    'Joomla\\Event\\SubscriberInterface',
];

$retyped = [];
$ownTypes = [];

foreach ($types as $type) {
    if ($type['own']) {
        $ownTypes[] = $type;
    } elseif ($type['formType'] !== '') {
        $retyped[] = $type;
    }
}

$prepareDom = $mixed || $retyped !== [] || $ownTypes !== [];

if ($prepareDom) {
    $uses[] = 'Joomla\\CMS\\Form\\Form';
}

if ($mixed) {
    $uses[] = 'Joomla\\Component\\Fields\\Administrator\\Plugin\\FieldsPlugin';
}

if ($m->service('database')) {
    $traits[]     = 'DatabaseAwareTrait';
    $interfaces[] = 'DatabaseAwareInterface';
    $uses[]       = 'Joomla\\Database\\DatabaseAwareInterface';
    $uses[]       = 'Joomla\\Database\\DatabaseAwareTrait';
}

if ($m->service('mailerFactory')) {
    $traits[]     = 'MailerFactoryAwareTrait';
    $interfaces[] = 'MailerFactoryAwareInterface';
    $uses[]       = 'Joomla\\CMS\\Mail\\MailerFactoryAwareInterface';
    $uses[]       = 'Joomla\\CMS\\Mail\\MailerFactoryAwareTrait';
}

if ($m->service('userFactory')) {
    $traits[]     = 'UserFactoryAwareTrait';
    $interfaces[] = 'UserFactoryAwareInterface';
    $uses[]       = 'Joomla\\CMS\\User\\UserFactoryAwareInterface';
    $uses[]       = 'Joomla\\CMS\\User\\UserFactoryAwareTrait';
}

$uses = array_values(array_unique($uses));
sort($uses, SORT_STRING);

$members = $slot('fields.class.members');
$names   = array_map(static fn(array $type): string => '"' . $type['name'] . '"', $types);
$body    = $traits !== [] || $mixed || $prepareDom || trim($members) !== '';

echo "<?php\n";
?>

/**
 * @package     <?= str_replace('\\', '.', $m->rootNamespace()) ?>

 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace <?= $m->extensionNamespace() ?>;

<?php foreach ($uses as $use) : ?>
use <?= $use ?>;
<?php endforeach; ?>

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Fields plugin offering the field type<?= \count($types) === 1 ? '' : 's' ?> <?= implode(', ', $names) ?> to custom fields.
 *
 * <?= $base ?> finds a field type by its layout in tmpl/, loads its parameters
 * from params/ and builds the form field from the field type's name.
 */
final class <?= $id($m->className()) ?> extends <?= $base ?> implements <?= implode(', ', $interfaces) ?>

{
<?php if (!$body) : ?>
}
<?php else : ?>
<?php foreach ($traits as $trait) : ?>
    use <?= $trait ?>;
<?php endforeach; ?>
<?php $first = $traits === []; ?>
<?php if ($mixed) : ?>
<?php if (!$first) : ?>

<?php endif; ?>
<?php $first = false; ?>
    /**
     * The field types building on FieldsListPlugin; the others build on FieldsPlugin.
     *
     * @var string[]
     */
    private const LIST_TYPES = [<?= implode(', ', array_map($str, $listTypes)) ?>];
<?php endif; ?>
<?php if (trim($members) !== '') : ?>
<?php if (!$first) : ?>

<?php endif; ?>
<?php $first = false; ?>
<?= $region('fields.class.members', $members, 1) ?>

<?php endif; ?>
<?php if ($prepareDom) : ?>
<?php if (!$first) : ?>

<?php endif; ?>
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
<?php if ($mixed) : ?>
        // FieldsListPlugin adds <option>s and validate="options", which only
        // suits the list types: the others skip it and go to FieldsPlugin.
        $fieldNode = \in_array($field->type, self::LIST_TYPES, true)
            ? parent::onCustomFieldsPrepareDom($field, $parent, $form)
            : FieldsPlugin::onCustomFieldsPrepareDom($field, $parent, $form);
<?php else : ?>
        $fieldNode = parent::onCustomFieldsPrepareDom($field, $parent, $form);
<?php endif; ?>

        if (!$fieldNode) {
            return $fieldNode;
        }
<?php foreach ($retyped as $type) : ?>

        if ($field->type === <?= $str($type['name']) ?>) {
            $fieldNode->setAttribute('type', <?= $str($type['formType']) ?>);
        }
<?php endforeach; ?>
<?php foreach ($ownTypes as $type) : ?>

        if ($field->type === <?= $str($type['name']) ?>) {
            // Rendered by src/Field/<?= $type['fieldClass'] ?>.php: Form looks for
            // <prefix>\<Type>Field in every prefix the form names.
            $fieldNode->setAttribute('addfieldprefix', <?= $str($m->rootNamespace() . '\\Field') ?>);
        }
<?php endforeach; ?>

        return $fieldNode;
    }
<?php endif; ?>
}
<?php endif; ?>
