<?php

/**
 * @package     Acme.Plugin.Fields.RecipeExtras
 *
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Acme\Plugin\Fields\RecipeExtras\Extension\RecipeExtras;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(RecipeExtras::class, function (Container $container) {
                $plugin = new RecipeExtras(
                    (array) PluginHelper::getPlugin('fields', 'recipeextras')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            })
        );
    }
};
