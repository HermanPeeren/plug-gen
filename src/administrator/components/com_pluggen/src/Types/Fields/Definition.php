<?php

/**
 * @package     Pluggen
 * @subpackage  Types.Fields
 *
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Component\Pluggen\Administrator\Types\Fields;

use Yepr\Component\Pluggen\Administrator\Generator\Metamodel\ManifestConfigInterface;
use Yepr\Component\Pluggen\Administrator\Generator\Metamodel\PluginTypeInterface;
use Yepr\Component\Pluggen\Administrator\Generator\Model\PluginModel;
use Yepr\Component\Pluggen\Administrator\Generator\Template\RendererAwareInterface;
use Yepr\Gen\Core\Emitter\PhpEmitter as Php;
use Yepr\Gen\Core\Emitter\XmlEmitter as Xml;
use Yepr\Gen\Core\Output\FileCollection;
use Yepr\Gen\Core\Output\ProtectedRegionMerger;
use Yepr\Gen\Core\Template\RendererInterface;

/**
 * Fields plugins: custom field types for com_fields.
 *
 * A fields plugin is wired by file convention, even more than a task plugin.
 * FieldsPlugin registers a field type for every tmpl/<type>.php, loads
 * params/<type>.xml into the field's edit form, and builds the form field from
 * a <field> node whose type is the field type's name and whose attributes are
 * the plugin's parameters merged with the field's own. So when the name of the
 * field type is also the name of a Joomla form field - time, color, url - the
 * plugin class has nothing left to do and is generated empty, as core's text
 * and integer plugins are.
 *
 * Code appears only where the convention runs out: a field type rendered by a
 * different form field than its name says, a form field of the plugin's own,
 * or a plugin mixing list types with other types under one class.
 *
 * @since  0.6.0
 */
final class Definition implements PluginTypeInterface, RendererAwareInterface, ManifestConfigInterface
{
    /**
     * The two base classes a field type can build on.
     *
     * FieldsListPlugin turns an "options" parameter into <option> elements and
     * adds validate="options"; everything else is FieldsPlugin.
     *
     * @var    string[]
     * @since  0.6.0
     */
    private const BASES = ['FieldsPlugin', 'FieldsListPlugin'];

    /**
     * The form field value asking for a form field class of the plugin's own.
     *
     * @var    string
     * @since  0.6.0
     */
    private const OWN = 'own';

    /**
     * Parameter names a field type cannot use.
     *
     * FieldsPlugin writes every parameter onto the <field> node as an attribute,
     * after setting these itself, so a parameter of the same name would replace
     * the field's name, type, label or its required flag. "options" is the list
     * types' own and is generated for them.
     *
     * @var    string[]
     * @since  0.6.0
     */
    private const RESERVED_PARAMS = [
        'name',
        'type',
        'label',
        'description',
        'required',
        'disabled',
        'showon',
        'validate',
        'addfieldprefix',
        'options',
    ];

    /**
     * The form field types Joomla itself ships, in Joomla\CMS\Form\Field.
     *
     * A form field of the plugin's own is found through addfieldprefix, which
     * Form puts in front of Joomla's own namespace for the rest of the request.
     * A class of the plugin's own named after one of these would therefore
     * replace Joomla's in every form rendered after it, which is why "own" is
     * refused for these names.
     *
     * @var    string[]
     * @since  0.6.0
     */
    private const CORE_FORM_FIELDS = [
        'accessiblemedia', 'accesslevel', 'aliastag', 'author', 'cachehandler', 'calendar', 'captcha',
        'category', 'checkbox', 'checkboxes', 'chromestyle', 'color', 'combo', 'componentlayout',
        'components', 'contenthistory', 'contentlanguage', 'contenttype', 'databaseconnection', 'date',
        'datetime', 'editor', 'email', 'file', 'filelist', 'folderlist', 'frontendlanguage', 'groupedlist',
        'headertag', 'hidden', 'imagelist', 'integer', 'language', 'lastvisitdaterange', 'limitbox', 'list',
        'media', 'menu', 'menuitem', 'meter', 'modalselect', 'modulelayout', 'moduleorder',
        'moduleposition', 'moduletag', 'note', 'number', 'ordering', 'password', 'plugins', 'pluginstatus',
        'predefinedlist', 'radio', 'radiobasic', 'range', 'redirectstatus', 'registrationdaterange', 'rules',
        'schemaorgcomponentsections', 'sessionhandler', 'spacer', 'sql', 'status', 'subform', 'tag',
        'telephone', 'templatestyle', 'text', 'textarea', 'time', 'timezone', 'transition', 'url', 'user',
        'useractive', 'usergrouplist', 'userstate', 'workflowcomponentsections', 'workflowcondition',
        'workflowstage',
    ];

    /**
     * The renderer for this bundle's templates.
     *
     * @var    RendererInterface
     * @since  0.6.0
     */
    private RendererInterface $renderer;

    /**
     * Set the template renderer.
     *
     * @param   RendererInterface  $renderer  The renderer for template files.
     *
     * @return  void
     *
     * @since   0.6.0
     */
    public function setRenderer(RendererInterface $renderer): void
    {
        $this->renderer = $renderer;
    }

    /**
     * The stable type id.
     *
     * @return  string  The id used in the model and in showon attributes.
     *
     * @since   0.6.0
     */
    public function id(): string
    {
        return 'fields';
    }

    /**
     * The Joomla plugin group this type generates into.
     *
     * @return  string  The plugin group.
     *
     * @since   0.6.0
     */
    public function group(): string
    {
        return 'fields';
    }

    /**
     * The untranslated label, used when no language string is available.
     *
     * @return  string  The label.
     *
     * @since   0.6.0
     */
    public function label(): string
    {
        return 'Fields (custom field types)';
    }

    /**
     * The absolute path of this bundle.
     *
     * @return  string  The bundle folder.
     *
     * @since   0.6.0
     */
    public function path(): string
    {
        return __DIR__;
    }

    /**
     * The absolute path of the type-specific form.
     *
     * @return  string  The form file.
     *
     * @since   0.6.0
     */
    public function formPath(): string
    {
        return __DIR__ . \DIRECTORY_SEPARATOR . 'form.xml';
    }

    /**
     * The insertion points this type offers.
     *
     * The plugin-wide ones only. The site output of a field type, and the input
     * of a form field of the plugin's own, belong to that field type, so they
     * are fields of the field type rather than entries in this list.
     *
     * @return  array<string, string>  Slot id => description.
     *
     * @since   0.6.0
     */
    public function slots(): array
    {
        $meta = json_decode((string) file_get_contents(__DIR__ . '/type.json'), true);

        return \is_array($meta['slots'] ?? null) ? $meta['slots'] : [];
    }

    /**
     * Type-specific validation, on top of the generic model validation.
     *
     * @param   PluginModel  $model  The model to check.
     *
     * @return  string[]  The problems found.
     *
     * @since   0.6.0
     */
    public function validate(PluginModel $model): array
    {
        $types = $this->fieldTypes($model);

        if ($types === []) {
            return ['A fields plugin needs at least one field type; that is what it adds to custom fields.'];
        }

        $errors = [];

        // FieldsPlugin reads the language through the application when it lists
        // its field types, so without the setter every custom fields screen
        // ends in a call on null.
        if (!$model->service('application')) {
            $errors[] = 'A fields plugin needs the application service: FieldsPlugin asks it for the language.';
        }

        $pluginParams = [];

        foreach ($model->params as $param) {
            if (\is_array($param)) {
                $pluginParams[(string) ($param['name'] ?? '')] = true;
            }
        }

        $seen = [];

        foreach ($types as $index => $type) {
            $position = $index + 1;
            $name     = (string) ($type['name'] ?? '');

            // The name becomes tmpl/<name>.php and params/<name>.xml, and is
            // what com_fields stores as the field's type.
            if (!preg_match('/^[a-z][a-z0-9]{0,49}$/', $name)) {
                $errors[] = \sprintf(
                    'Field type %d needs a name of lowercase letters and digits, starting with a letter, such as "time".',
                    $position
                );

                continue;
            }

            if (isset($seen[$name])) {
                $errors[] = \sprintf('Two field types share the name "%s"; they would share one layout file.', $name);
            }

            $seen[$name] = true;

            $base = (string) ($type['base'] ?? '');

            if ($base !== '' && !\in_array($base, self::BASES, true)) {
                $errors[] = \sprintf('Field type "%s" builds on "%s"; choose FieldsPlugin or FieldsListPlugin.', $name, $base);
            }

            $formField = trim((string) ($type['formField'] ?? ''));

            if ($formField === self::OWN) {
                if (\in_array($name, self::CORE_FORM_FIELDS, true)) {
                    $errors[] = \sprintf(
                        'Field type "%s" cannot have a form field of its own: Joomla has a "%s" form field, '
                        . 'and the plugin\'s class would replace it in every form after this one.',
                        $name,
                        $name
                    );
                }
            } elseif ($formField !== '' && !preg_match('/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)?$/', $formField)) {
                $errors[] = \sprintf(
                    'Field type "%s" names the form field "%s", which is not a form field type name such as "time".',
                    $name,
                    $formField
                );
            }

            $errors = array_merge($errors, $this->validateParams($name, $type, $pluginParams));
        }

        return $errors;
    }

    /**
     * The language keys a fields plugin needs on top of the generic ones.
     *
     * The key a field type is listed under is built by
     * FieldsPlugin::onCustomFieldsGetTypes(): PLG_FIELDS_<ELEMENT>_LABEL when
     * the type is named like the plugin, PLG_FIELDS_<ELEMENT>_<TYPE>_LABEL
     * otherwise, passed through Text::sprintf() with the lowercased key - hence
     * the "(%s)" core puts in every one of them.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  array<string, string>  Language key => text.
     *
     * @since   0.6.0
     */
    public function languageKeys(PluginModel $model): array
    {
        $keys = [];

        foreach ($this->prepared($model) as $type) {
            // A literal percent sign would be read as a placeholder by sprintf.
            $keys[$type['labelKey']] = str_replace('%', '%%', $type['label']) . ' (%s)';
        }

        foreach ($this->sharedParams($model) as $param) {
            $keys[$param['labelKey']] = $param['label'];

            foreach ($param['options'] as $option) {
                if ($option['generated']) {
                    $keys[$option['key']] = $option['label'];
                }
            }
        }

        if ($this->hasListTypes($model)) {
            $prefix = $model->languagePrefix();

            $keys[$prefix . '_PARAMS_OPTIONS_LABEL']       = 'Options';
            $keys[$prefix . '_PARAMS_OPTIONS_NAME_LABEL']  = 'Text';
            $keys[$prefix . '_PARAMS_OPTIONS_VALUE_LABEL'] = 'Value';
        }

        return $keys;
    }

    /**
     * The plugin-wide defaults of the field parameters, for the manifest.
     *
     * Core declares every field parameter twice: per field in params/<type>.xml,
     * and once more in the manifest as the plugin setting a field falls back to
     * when its own is left empty. A parameter name used by two field types of
     * the same plugin is one plugin setting, so it appears here once.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  string[]  The lines, relative to the fieldset.
     *
     * @since   0.6.0
     */
    public function manifestConfigFields(PluginModel $model): array
    {
        $lines = [];

        foreach ($this->sharedParams($model) as $param) {
            if ($lines !== []) {
                $lines[] = '';
            }

            $lines = array_merge($lines, $this->paramLines($param, false));
        }

        if ($this->hasListTypes($model)) {
            if ($lines !== []) {
                $lines[] = '';
            }

            $lines = array_merge($lines, $this->optionsLines($model));
        }

        return $lines;
    }

    /**
     * Contribute the plugin class, a layout and a parameter form per field type,
     * and a form field class per field type that asks for one of its own.
     *
     * @param   PluginModel     $model  The plugin model.
     * @param   FileCollection  $files  The collection to add to.
     *
     * @return  void
     *
     * @since   0.6.0
     */
    public function generate(PluginModel $model, FileCollection $files): void
    {
        // The marker tag is this component's, so a file generated here never
        // carries another tool's.
        $merger = new ProtectedRegionMerger(self::REGION_TAG);
        $types  = $this->prepared($model);

        $listTypes = [];

        foreach ($types as $type) {
            if ($type['base'] === 'FieldsListPlugin') {
                $listTypes[] = $type['name'];
            }
        }

        $helpers = [
            'm'      => $model,
            'str'    => static fn(mixed $value): string => Php::string($value),
            'id'     => static fn(string $value): string => Php::identifier($value),
            'region' => static fn(string $slot, string $code = '', int $levels = 2): string
                => $merger->region($slot, Php::indentBlock($code, $levels), $levels),
            'slot'   => static fn(string $slot): string => $model->slot($slot),
        ];

        $files->add(
            'src/Extension/' . Php::identifier($model->className()) . '.php',
            $this->renderer->render(__DIR__ . '/templates/Extension.php.tpl', $helpers + [
                'types'     => $types,
                'listTypes' => $listTypes,
                // Mixing list types with other types under one class means
                // FieldsListPlugin's options must be kept away from the others.
                'mixed'     => $listTypes !== [] && \count($listTypes) < \count($types),
            ])
        );

        foreach ($types as $type) {
            $files->add(
                'tmpl/' . $type['name'] . '.php',
                $this->renderer->render(__DIR__ . '/templates/Layout.php.tpl', $helpers + ['type' => $type])
            );

            $paramLines = [];

            foreach ($type['params'] as $param) {
                if ($paramLines !== []) {
                    $paramLines[] = '';
                }

                $paramLines = array_merge($paramLines, $this->paramLines($param, true));
            }

            if ($type['base'] === 'FieldsListPlugin') {
                if ($paramLines !== []) {
                    $paramLines[] = '';
                }

                $paramLines = array_merge($paramLines, $this->optionsLines($model));
            }

            if ($paramLines !== []) {
                $files->add(
                    'params/' . $type['name'] . '.xml',
                    $this->renderer->render(__DIR__ . '/templates/Params.xml.tpl', [
                        'm'     => $model,
                        'type'  => $type,
                        'lines' => $paramLines,
                        'text'  => static fn(mixed $value): string => Xml::text($value),
                    ])
                );
            }

            if ($type['own']) {
                $files->add(
                    'src/Field/' . $type['fieldClass'] . '.php',
                    $this->renderer->render(__DIR__ . '/templates/FormField.php.tpl', $helpers + ['type' => $type])
                );
            }
        }
    }

    /**
     * Check the parameters of one field type.
     *
     * @param   string                $typeName      The field type's name.
     * @param   array<string, mixed>  $type          The field type.
     * @param   array<string, bool>   $pluginParams  The names of the plugin's own parameters.
     *
     * @return  string[]  The problems found.
     *
     * @since   0.6.0
     */
    private function validateParams(string $typeName, array $type, array $pluginParams): array
    {
        $errors = [];
        $seen   = [];

        foreach ($this->rows($type['params'] ?? []) as $index => $param) {
            $name = (string) ($param['name'] ?? '');

            if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                $errors[] = \sprintf('Parameter %d of field type "%s" has no valid name.', $index + 1, $typeName);

                continue;
            }

            if (isset($seen[$name])) {
                $errors[] = \sprintf('Field type "%s" has two parameters named "%s".', $typeName, $name);
            }

            $seen[$name] = true;

            if (\in_array($name, self::RESERVED_PARAMS, true)) {
                $errors[] = \sprintf(
                    'Field type "%s" cannot have a parameter named "%s": every parameter becomes an attribute '
                    . 'of the form field, and this one is already set by com_fields.',
                    $typeName,
                    $name
                );
            }

            if (isset($pluginParams[$name])) {
                $errors[] = \sprintf(
                    'Parameter "%s" of field type "%s" is also a plugin parameter; the manifest would declare it twice.',
                    $name,
                    $typeName
                );
            }

            $fieldType = (string) ($param['type'] ?? '');

            if ($fieldType !== '' && !preg_match('/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)?$/', $fieldType)) {
                $errors[] = \sprintf(
                    'Parameter "%s" of field type "%s" has the form field type "%s", which is not a type name such as "text".',
                    $name,
                    $typeName,
                    $fieldType
                );
            }
        }

        return $errors;
    }

    /**
     * The field types from the model, as a plain list.
     *
     * A row without a name is what a repeatable subform posts when somebody
     * added a row and left it, so it is skipped rather than reported.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  array<int, array<string, mixed>>  The field types.
     *
     * @since   0.6.0
     */
    private function fieldTypes(PluginModel $model): array
    {
        $types = [];

        foreach ($this->rows($model->config('fieldTypes', [])) as $type) {
            if (trim((string) ($type['name'] ?? '')) !== '') {
                $types[] = $type;
            }
        }

        return $types;
    }

    /**
     * The field types with everything the templates need worked out.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  array<int, array{name: string, label: string, labelKey: string, base: string,
     *          formType: string, own: bool, fieldClass: string, code: string, inputCode: string,
     *          params: array<int, array<string, mixed>>}>  The field types.
     *
     * @since   0.6.0
     */
    private function prepared(PluginModel $model): array
    {
        $prepared = [];

        foreach ($this->fieldTypes($model) as $type) {
            $name      = trim((string) ($type['name'] ?? ''));
            $formField = trim((string) ($type['formField'] ?? ''));
            $base      = (string) ($type['base'] ?? '');
            $own       = $formField === self::OWN;

            $params = [];

            foreach ($this->rows($type['params'] ?? []) as $param) {
                if (trim((string) ($param['name'] ?? '')) !== '') {
                    $params[] = $this->param($model, $param);
                }
            }

            $prepared[] = [
                'name'       => $name,
                'label'      => trim((string) ($type['label'] ?? '')) !== ''
                    ? trim((string) $type['label'])
                    : ucfirst($name),
                'labelKey'   => $this->typeLabelKey($model, $name),
                'base'       => \in_array($base, self::BASES, true) ? $base : 'FieldsPlugin',
                // The form field the <field> node gets as its type, when that is
                // not the field type's own name. Empty when nothing has to change.
                'formType'   => $own || $formField === $name ? '' : $formField,
                'own'        => $own,
                'fieldClass' => ucfirst($name) . 'Field',
                'code'       => trim((string) ($type['code'] ?? '')),
                'inputCode'  => trim((string) ($type['inputCode'] ?? '')),
                'params'     => $params,
            ];
        }

        return $prepared;
    }

    /**
     * One field parameter, with its language keys and options worked out.
     *
     * @param   PluginModel           $model  The plugin model.
     * @param   array<string, mixed>  $param  The parameter as stored.
     *
     * @return  array<string, mixed>  The parameter.
     *
     * @since   0.6.0
     */
    private function param(PluginModel $model, array $param): array
    {
        $name     = trim((string) ($param['name'] ?? ''));
        $type     = trim((string) ($param['type'] ?? ''));
        $labelKey = $model->languagePrefix() . '_PARAMS_' . strtoupper($name) . '_LABEL';

        return [
            'name'     => $name,
            'type'     => $type === '' ? 'text' : $type,
            'label'    => trim((string) ($param['label'] ?? '')) !== ''
                ? trim((string) $param['label'])
                : ucwords(str_replace('_', ' ', $name)),
            'labelKey' => $labelKey,
            'default'  => trim((string) ($param['default'] ?? '')),
            'options'  => $this->options($param['options'] ?? null, substr($labelKey, 0, -\strlen('_LABEL'))),
        ];
    }

    /**
     * The options of a list or radio parameter.
     *
     * Stored as the form posts them, one "value=Label" per line, or as a
     * value => label map when a model is written by hand. A line without "=" is
     * its own label. A label that already is a language key - JYES, JNO - is
     * used as it is; any other gets a key of its own.
     *
     * @param   mixed   $stored     The options as stored.
     * @param   string  $keyPrefix  The parameter's key prefix, without _LABEL.
     *
     * @return  array<int, array{value: string, label: string, key: string, generated: bool}>  The options.
     *
     * @since   0.6.0
     */
    private function options(mixed $stored, string $keyPrefix): array
    {
        $pairs = [];

        if (\is_array($stored)) {
            foreach ($stored as $value => $label) {
                $pairs[] = [(string) $value, (string) $label];
            }
        } elseif (\is_string($stored)) {
            foreach (preg_split('/\R/', $stored) ?: [] as $line) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                $equals  = strpos($line, '=');
                $pairs[] = $equals === false
                    ? [$line, $line]
                    : [trim(substr($line, 0, $equals)), trim(substr($line, $equals + 1))];
            }
        }

        $options = [];
        $used    = [];

        foreach ($pairs as $position => [$value, $label]) {
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $label)) {
                $options[] = ['value' => $value, 'label' => $label, 'key' => $label, 'generated' => false];

                continue;
            }

            $tail = trim(strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $value)), '_');

            if ($tail === '' || isset($used[$tail])) {
                $tail = (string) ($position + 1);
            }

            $used[$tail] = true;
            $options[]   = [
                'value'     => $value,
                'label'     => $label === '' ? $value : $label,
                'key'       => $keyPrefix . '_OPTION_' . $tail,
                'generated' => true,
            ];
        }

        return $options;
    }

    /**
     * The field parameters of all field types, each name once.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  array<string, array<string, mixed>>  Name => parameter, first definition wins.
     *
     * @since   0.6.0
     */
    private function sharedParams(PluginModel $model): array
    {
        $params = [];

        foreach ($this->prepared($model) as $type) {
            foreach ($type['params'] as $param) {
                $params[$param['name']] ??= $param;
            }
        }

        return $params;
    }

    /**
     * Whether any field type builds on FieldsListPlugin.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  boolean  True when there is a list type.
     *
     * @since   0.6.0
     */
    private function hasListTypes(PluginModel $model): bool
    {
        foreach ($this->prepared($model) as $type) {
            if ($type['base'] === 'FieldsListPlugin') {
                return true;
            }
        }

        return false;
    }

    /**
     * One parameter as a <field> element.
     *
     * Per field, a parameter has no default and a list or radio parameter starts
     * with "Use Global": an empty value is skipped when the field's parameters
     * are merged over the plugin's, so empty is what makes the plugin setting
     * apply. The plugin setting itself carries the default.
     *
     * @param   array<string, mixed>  $param     The parameter.
     * @param   boolean               $perField  True for params/<type>.xml, false for the manifest.
     *
     * @return  string[]  The lines, indented relative to the fieldset.
     *
     * @since   0.6.0
     */
    private function paramLines(array $param, bool $perField): array
    {
        $type    = (string) $param['type'];
        $options = (array) $param['options'];
        $global  = $perField && \in_array($type, ['list', 'radio'], true);

        $lines   = [];
        $lines[] = '<field';
        $lines[] = "\t" . 'name="' . Xml::attr($param['name']) . '"';
        $lines[] = "\t" . 'type="' . Xml::attr($type) . '"';
        $lines[] = "\t" . 'label="' . Xml::attr($param['labelKey']) . '"';

        if (!$perField && $param['default'] !== '') {
            $lines[] = "\t" . 'default="' . Xml::attr($param['default']) . '"';
        }

        if ($type === 'number') {
            $lines[] = "\t" . 'filter="integer"';
        }

        if ($options === [] && !$global) {
            $lines[] = '/>';

            return $lines;
        }

        $lines[] = "\t" . '>';

        if ($global) {
            $lines[] = "\t" . '<option value="">COM_FIELDS_FIELD_USE_GLOBAL</option>';
        }

        foreach ($options as $option) {
            $lines[] = "\t" . '<option value="' . Xml::attr($option['value']) . '">' . Xml::text($option['key']) . '</option>';
        }

        $lines[] = '</field>';

        return $lines;
    }

    /**
     * The "options" parameter FieldsListPlugin reads its <option>s from.
     *
     * The same subform core's list and radio plugins declare: one row per
     * option, the text and the stored value.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  string[]  The lines, indented relative to the fieldset.
     *
     * @since   0.6.0
     */
    private function optionsLines(PluginModel $model): array
    {
        $prefix = Xml::attr($model->languagePrefix() . '_PARAMS_OPTIONS');

        return [
            '<field',
            "\t" . 'name="options"',
            "\t" . 'type="subform"',
            "\t" . 'label="' . $prefix . '_LABEL"',
            "\t" . 'layout="joomla.form.field.subform.repeatable-table"',
            "\t" . 'icon="list"',
            "\t" . 'multiple="true"',
            "\t" . '>',
            "\t" . '<form>',
            "\t\t" . '<field',
            "\t\t\t" . 'name="name"',
            "\t\t\t" . 'type="text"',
            "\t\t\t" . 'label="' . $prefix . '_NAME_LABEL"',
            "\t\t" . '/>',
            '',
            "\t\t" . '<field',
            "\t\t\t" . 'name="value"',
            "\t\t\t" . 'type="text"',
            "\t\t\t" . 'label="' . $prefix . '_VALUE_LABEL"',
            "\t\t" . '/>',
            "\t" . '</form>',
            '</field>',
        ];
    }

    /**
     * The language key a field type is listed under.
     *
     * Mirrors FieldsPlugin::onCustomFieldsGetTypes(): the type's name, prefixed
     * with the plugin element unless the two are the same.
     *
     * @param   PluginModel  $model  The plugin model.
     * @param   string       $name   The field type's name.
     *
     * @return  string  The language key.
     *
     * @since   0.6.0
     */
    private function typeLabelKey(PluginModel $model, string $name): string
    {
        $prefix = $model->languagePrefix();

        return strtoupper($name) === strtoupper($model->elementName())
            ? $prefix . '_LABEL'
            : $prefix . '_' . strtoupper($name) . '_LABEL';
    }

    /**
     * The array rows of a stored list, whatever keys a subform gave them.
     *
     * @param   mixed  $rows  The stored list.
     *
     * @return  array<int, array<string, mixed>>  The rows that are arrays.
     *
     * @since   0.6.0
     */
    private function rows(mixed $rows): array
    {
        $clean = [];

        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (\is_array($row)) {
                $clean[] = $row;
            }
        }

        return $clean;
    }
}
