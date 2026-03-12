<?php
declare(strict_types=1);

namespace SuperSoft\Component\MailMerger\Administrator\Extension;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Dispatcher\DispatcherInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;

class MailMergerComponent implements ComponentInterface
{
    protected ComponentDispatcherFactoryInterface $dispatcherFactory;
    protected ?MVCFactoryInterface $mvcFactory = null;

    public function __construct(ComponentDispatcherFactoryInterface $dispatcherFactory)
    {
        $this->dispatcherFactory = $dispatcherFactory;
    }

    public function boot(CMSApplicationInterface $app): void {}

    public function getDispatcher(CMSApplicationInterface $application): DispatcherInterface
    {
        return $this->dispatcherFactory->createDispatcher($application);
    }

    public function getMVCFactory(): MVCFactoryInterface
    {
        return $this->mvcFactory;
    }

    public function setMVCFactory(MVCFactoryInterface $factory): void
    {
        $this->mvcFactory = $factory;
    }

    public function execute(CMSApplicationInterface $application, Input $input): void
    {
        if (!$input->getCmd('view')) {
            $input->set('view', 'controlpanel');
        }
    }
}
