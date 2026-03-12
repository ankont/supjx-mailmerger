<?php
declare(strict_types=1);

use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use SuperSoft\Component\MailMerger\Administrator\Extension\MailMergerComponent;

return new class implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            ComponentInterface::class,
            function (Container $container) {
                return new MailMergerComponent($container->get(ComponentDispatcherFactoryInterface::class));
            }
        );

        $container->registerServiceProvider(new MVCFactory('\\SuperSoft\\Component\\MailMerger'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\SuperSoft\\Component\\MailMerger'));
    }
};
