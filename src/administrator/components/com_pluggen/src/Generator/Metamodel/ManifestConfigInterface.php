<?php

/**
 * @package     Pluggen
 * @subpackage  Generator
 *
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Component\Pluggen\Administrator\Generator\Metamodel;

use Yepr\Component\Pluggen\Administrator\Generator\Model\PluginModel;

/**
 * A plugin type that adds settings of its own to the manifest's <config>.
 *
 * Optional, beside `PluginTypeInterface` rather than part of it, because most
 * types have nothing to add: the plugin's own parameters from the Plugin
 * Parameters tab already reach the manifest without help. A fields plugin is
 * the exception. Each field type it offers declares parameters per field, and
 * core repeats every one of them in the manifest as the plugin-wide default the
 * field falls back to - so the type, which knows those parameters, writes them.
 *
 * @since  0.6.0
 */
interface ManifestConfigInterface
{
    /**
     * The <field> elements to add to <config><fields name="params"><fieldset name="basic">.
     *
     * Returned as lines of XML indented relative to the fieldset, with tabs, so
     * the manifest generator only has to put its own indentation in front. Every
     * value in them must already be escaped for XML.
     *
     * @param   PluginModel  $model  The plugin model.
     *
     * @return  string[]  The lines, empty when the type adds nothing.
     *
     * @since   0.6.0
     */
    public function manifestConfigFields(PluginModel $model): array;
}
