<?php

declare(strict_types=1);

namespace Yepr\Component\Pluggen\Tests\Unit;

use Yepr\Component\Pluggen\Administrator\Generator\Metamodel\TypeRegistry;
use Yepr\Component\Pluggen\Administrator\Generator\Model\PluginModel;
use Yepr\Gen\Core\Output\FileCollection;
use Yepr\Gen\Core\Pipeline;
use Yepr\Component\Pluggen\Administrator\Generator\Target\PluginTarget;
use Yepr\Component\Pluggen\Tests\TestCase;

/**
 * The fields plugin type: custom field types for com_fields.
 *
 * FieldsPlugin works by file convention - a layout per type in tmpl/, a form
 * per type in params/, a language key built from the plugin element and the
 * type name - so these tests pin the parts of that convention a slip would
 * break without any error message: a type that is not listed, a label shown as
 * a raw key, a parameter that never reaches the form field.
 */
final class FieldsTypeTest extends TestCase
{
    public function testTheFieldsTypeIsRegisteredAndSelectable(): void
    {
        $registry = TypeRegistry::default();

        $this->assertTrue($registry->has('fields'));
        $this->assertTrue($registry->hasGroup('fields'));
        $this->assertSame('fields', $registry->get('fields')->group());
        $this->assertTrue(\in_array('fields', array_keys(array_filter($registry->availability())), true));
    }

    public function testTheTimePluginIsALayoutAParameterFormAndAnEmptyClass(): void
    {
        $files = $this->generate('fields-time');

        $this->assertSame(
            [
                'language/en-GB/plg_fields_time.ini',
                'language/en-GB/plg_fields_time.sys.ini',
                'params/time.xml',
                'services/provider.php',
                'src/Extension/Time.php',
                'time.xml',
                'tmpl/time.php',
            ],
            $files->paths()
        );

        // Named like Joomla's time form field, the type needs no code at all:
        // FieldsPlugin builds <field type="time"> by itself.
        $class = $files->get('src/Extension/Time.php');

        $this->assertStringContainsString(
            "final class Time extends FieldsPlugin implements SubscriberInterface\n{\n}\n",
            $class
        );
        $this->assertStringContainsString('use Joomla\\Component\\Fields\\Administrator\\Plugin\\FieldsPlugin;', $class);
        $this->assertStringNotContainsString('onCustomFieldsPrepareDom', $class);
    }

    /** FieldsPlugin reads the language through the application. */
    public function testTheProviderSetsTheApplication(): void
    {
        $provider = $this->generate('fields-time')->get('services/provider.php');

        $this->assertStringContainsString("PluginHelper::getPlugin('fields', 'time')", $provider);
        $this->assertStringContainsString('$plugin->setApplication(Factory::getApplication());', $provider);
    }

    public function testManifestInstallsParamsAndTmpl(): void
    {
        $manifest = $this->generate('fields-time')->get('time.xml');

        $this->assertStringContainsString('<extension type="plugin" group="fields" method="upgrade">', $manifest);
        $this->assertStringContainsString('<folder>params</folder>', $manifest);
        $this->assertStringContainsString('<folder>tmpl</folder>', $manifest);
        $this->assertStringContainsString('<folder plugin="time">services</folder>', $manifest);
    }

    /**
     * Each field parameter is declared twice, as core does: per field without a
     * default, and in the manifest as the plugin-wide default an empty field
     * setting falls back to.
     */
    public function testFieldParametersAreAlsoPluginWideDefaults(): void
    {
        $files    = $this->generate('fields-time');
        $params   = $files->get('params/time.xml');
        $manifest = $files->get('time.xml');

        $this->assertStringContainsString('<fields name="fieldparams">', $params);
        $this->assertStringContainsString('<fieldset name="fieldparams">', $params);

        foreach (['min', 'max', 'step'] as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $params);
            $this->assertStringContainsString('name="' . $name . '"', $manifest);
            $this->assertStringContainsString(
                'label="PLG_FIELDS_TIME_PARAMS_' . strtoupper($name) . '_LABEL"',
                $params
            );
        }

        $this->assertStringNotContainsString('default=', $params);
        $this->assertStringContainsString('default="60"', $manifest);
        $this->assertStringContainsString('<fieldset name="basic">', $manifest);
    }

    /**
     * FieldsPlugin::onCustomFieldsGetTypes() looks for PLG_FIELDS_<ELEMENT>_LABEL
     * when the type is named like the plugin, and PLG_FIELDS_<ELEMENT>_<type>_LABEL
     * otherwise. A missing key shows the raw key in the type list.
     */
    public function testTheTypeLabelKeyFollowsCore(): void
    {
        $time = $this->generate('fields-time')->get('language/en-GB/plg_fields_time.ini');

        $this->assertStringContainsString('PLG_FIELDS_TIME_LABEL="Time (%s)"', $time);
        $this->assertStringContainsString('PLG_FIELDS_TIME_PARAMS_STEP_LABEL="Step (seconds)"', $time);

        $extras = $this->generate('fields-recipe-extras')->get('language/en-GB/plg_fields_recipeextras.ini');

        $this->assertStringContainsString('PLG_FIELDS_RECIPEEXTRAS_DIFFICULTY_LABEL="Difficulty (%s)"', $extras);

        // A double quote is escaped with a backslash, never with "_QQ_".
        $this->assertStringContainsString('PLG_FIELDS_RECIPEEXTRAS_RATING_LABEL="Star \\"rating\\" (%s)"', $extras);
        $this->assertStringNotContainsString('_QQ_', $extras);
    }

    /** A list or radio parameter per field starts with "Use Global"; its plugin-wide twin does not. */
    public function testListParametersOfferUseGlobalPerFieldOnly(): void
    {
        $files    = $this->generate('fields-recipe-extras');
        $params   = $files->get('params/rating.xml');
        $manifest = $files->get('recipeextras.xml');

        $this->assertStringContainsString('<option value="">COM_FIELDS_FIELD_USE_GLOBAL</option>', $params);
        $this->assertStringNotContainsString('COM_FIELDS_FIELD_USE_GLOBAL', $manifest);

        // A label that is a language key already is used as it is.
        $this->assertStringContainsString('<option value="1">JYES</option>', $params);
        $this->assertStringContainsString('<option value="1">JYES</option>', $manifest);
    }

    /**
     * FieldsListPlugin reads its <option>s from an "options" parameter, so a
     * list type gets that subform, per field and plugin-wide, as core's list
     * plugin has it.
     */
    public function testAListTypeGetsTheOptionsSubform(): void
    {
        $files = $this->generate('fields-recipe-extras');

        $this->assertStringContainsString('name="options"', $files->get('params/difficulty.xml'));
        $this->assertStringContainsString('type="subform"', $files->get('params/difficulty.xml'));
        $this->assertStringNotContainsString('name="options"', $files->get('params/rating.xml'));
        $this->assertStringContainsString('name="options"', $files->get('recipeextras.xml'));
    }

    /**
     * One class serves every type of the plugin. When list types and other
     * types share it, the others must not get FieldsListPlugin's options and
     * validate="options", so they go to FieldsPlugin directly.
     */
    public function testMixedBasesKeepTheListBehaviourToTheListTypes(): void
    {
        $class = $this->generate('fields-recipe-extras')->get('src/Extension/RecipeExtras.php');

        $this->assertStringContainsString('extends FieldsListPlugin implements SubscriberInterface', $class);
        $this->assertStringContainsString("private const LIST_TYPES = ['difficulty'];", $class);
        $this->assertStringContainsString('? parent::onCustomFieldsPrepareDom($field, $parent, $form)', $class);
        $this->assertStringContainsString(': FieldsPlugin::onCustomFieldsPrepareDom($field, $parent, $form);', $class);
    }

    /** Another form field than the type's name is set on the node. */
    public function testAnotherFormFieldIsSetAsTheNodeType(): void
    {
        $class = $this->generate('fields-recipe-extras')->get('src/Extension/RecipeExtras.php');

        $this->assertStringContainsString("if (\$field->type === 'difficulty') {", $class);
        $this->assertStringContainsString("\$fieldNode->setAttribute('type', 'radio');", $class);
    }

    /** A form field of the plugin's own: the class, and the prefix Form finds it by. */
    public function testAnOwnFormFieldGetsAClassAndTheFieldPrefix(): void
    {
        $files = $this->generate('fields-recipe-extras');
        $class = $files->get('src/Extension/RecipeExtras.php');
        $field = $files->get('src/Field/RatingField.php');

        $this->assertStringContainsString(
            "\$fieldNode->setAttribute('addfieldprefix', 'Acme\\\\Plugin\\\\Fields\\\\RecipeExtras\\\\Field');",
            $class
        );
        $this->assertStringContainsString('namespace Acme\\Plugin\\Fields\\RecipeExtras\\Field;', $field);
        $this->assertStringContainsString('final class RatingField extends FormField', $field);
        $this->assertStringContainsString("protected \$type = 'Rating';", $field);
        $this->assertStringContainsString('// <pluggen id="fields.input.rating">', $field);
        $this->assertStringContainsString("\\defined('_JEXEC') or die;", $field);
    }

    /** The layout escapes by default and leaves a protected region for custom output. */
    public function testTheLayoutEscapesAndHasARegion(): void
    {
        $files  = $this->generate('fields-time');
        $layout = $files->get('tmpl/time.php');

        $this->assertStringContainsString("\\defined('_JEXEC') or die;", $layout);
        $this->assertStringContainsString("if (\$value === '' || \$value === null || \$value === []) {", $layout);
        $this->assertStringContainsString('if (\\is_array($value)) {', $layout);
        $this->assertStringContainsString('// <pluggen id="fields.layout.time">', $layout);
        $this->assertStringContainsString("echo htmlspecialchars((string) \$value, ENT_QUOTES, 'UTF-8');", $layout);

        $rating = $this->generate('fields-recipe-extras')->get('tmpl/rating.php');

        $this->assertStringContainsString("str_repeat('&#9733;', \$stars)", $rating);
        $this->assertStringNotContainsString('htmlspecialchars((string) $value', $rating);

        // A list type shows the text of the chosen options, not the values.
        $difficulty = $this->generate('fields-recipe-extras')->get('tmpl/difficulty.php');

        $this->assertStringContainsString('$this->getOptionsFromField($field)', $difficulty);
        $this->assertStringContainsString('use Joomla\\CMS\\Language\\Text;', $difficulty);
    }

    public function testTheFixtureModelsAreValid(): void
    {
        foreach (['fields-time', 'fields-recipe-extras'] as $fixture) {
            $json = (string) file_get_contents(PLUGGEN_TEST_ROOT . '/Fixtures/models/' . $fixture . '.json');

            $this->assertSame([], TypeRegistry::default()->get('fields')->validate(PluginModel::fromJson($json)), $fixture);
        }
    }

    public function testInvalidFieldTypesAreRefused(): void
    {
        $cases = [
            'no field types at all'      => [],
            'capital in the name'        => [['name' => 'Time']],
            'name with a dash'           => [['name' => 'my-time']],
            'name with a dot'            => [['name' => '../time']],
            'duplicate name'             => [['name' => 'time'], ['name' => 'time']],
            'unknown base'               => [['name' => 'time', 'base' => 'CMSPlugin']],
            'form field not a name'      => [['name' => 'when', 'formField' => 'time"/>']],
            // Form puts the plugin's prefix first for the rest of the request,
            // so an own "text" field would replace Joomla's everywhere.
            'own field with a core name' => [['name' => 'text', 'formField' => 'own']],
            'parameter without a name'   => [['name' => 'time', 'params' => [['type' => 'text']]]],
            'parameter named type'       => [['name' => 'time', 'params' => [['name' => 'type']]]],
            'parameter named options'    => [['name' => 'time', 'params' => [['name' => 'options']]]],
            'duplicate parameter'        => [['name' => 'time', 'params' => [['name' => 'min'], ['name' => 'min']]]],
            'parameter type not a name'  => [['name' => 'time', 'params' => [['name' => 'min', 'type' => 'x y']]]],
        ];

        foreach ($cases as $label => $types) {
            $errors = TypeRegistry::default()->get('fields')->validate(PluginModel::fromArray($this->model($types)));

            $this->assertNotEmpty($errors, 'Expected a validation error for: ' . $label);
        }
    }

    public function testTheApplicationServiceIsRequired(): void
    {
        $model = $this->model([['name' => 'time']]);

        $model['plugin']['services'] = [];

        $this->assertNotEmpty(TypeRegistry::default()->get('fields')->validate(PluginModel::fromArray($model)));
    }

    /** A field parameter named like a plugin parameter would be declared twice in the manifest. */
    public function testAFieldParameterCannotRepeatAPluginParameter(): void
    {
        $model = $this->model([['name' => 'time', 'params' => [['name' => 'step']]]]);

        $model['plugin']['params'] = [['name' => 'step', 'type' => 'number']];

        $this->assertNotEmpty(TypeRegistry::default()->get('fields')->validate(PluginModel::fromArray($model)));
    }

    /** A type without parameters gets no params/ form, and a plugin with none no params folder. */
    public function testATypeWithoutParametersGetsNoForm(): void
    {
        $files = (new Pipeline())->run(
            PluginModel::fromArray($this->model([['name' => 'color', 'label' => 'Colour']])),
            PluginTarget::default()
        );

        $this->assertTrue($files->has('tmpl/color.php'));
        $this->assertFalse($files->has('params/color.xml'));
        $this->assertStringNotContainsString('<folder>params</folder>', $files->get('time.xml'));
        $this->assertStringNotContainsString('<config>', $files->get('time.xml'));
        $this->assertStringContainsString(
            'PLG_FIELDS_TIME_COLOR_LABEL="Colour (%s)"',
            $files->get('language/en-GB/plg_fields_time.ini')
        );
    }

    /** Options written by hand as a map work as well as the form's "value=Label" lines. */
    public function testOptionsMayBeAMap(): void
    {
        $files = (new Pipeline())->run(
            PluginModel::fromArray($this->model([[
                'name'   => 'time',
                'params' => [['name' => 'filter', 'type' => 'list', 'options' => ['' => 'None', 'USER_UTC' => 'User time zone']]],
            ]])),
            PluginTarget::default()
        );

        $params = $files->get('params/time.xml');

        $this->assertStringContainsString('<option value="USER_UTC">PLG_FIELDS_TIME_PARAMS_FILTER_OPTION_USER_UTC</option>', $params);
        $this->assertStringContainsString(
            'PLG_FIELDS_TIME_PARAMS_FILTER_OPTION_USER_UTC="User time zone"',
            $files->get('language/en-GB/plg_fields_time.ini')
        );
    }

    private function generate(string $fixture): FileCollection
    {
        $json = (string) file_get_contents(PLUGGEN_TEST_ROOT . '/Fixtures/models/' . $fixture . '.json');

        return (new Pipeline())->run(PluginModel::fromJson($json), PluginTarget::default());
    }

    /** @param array<int, array<string, mixed>> $types */
    private function model(array $types): array
    {
        return [
            'modelVersion' => PluginModel::CURRENT_VERSION,
            'plugin'       => [
                'group'        => 'fields',
                'name'         => 'Time',
                'orgNamespace' => 'Acme',
                'version'      => '1.0.0',
                'services'     => ['application' => true],
            ],
            'type'         => ['id' => 'fields', 'config' => ['fieldTypes' => $types]],
        ];
    }
}
