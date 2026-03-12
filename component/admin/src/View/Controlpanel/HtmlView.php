<?php
declare(strict_types=1);

namespace SuperSoft\Component\MailMerger\Administrator\View\Controlpanel;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

class HtmlView extends BaseHtmlView
{
    protected $params;

    public function display($tpl = null)
    {
        $this->addToolbar();
        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        ToolbarHelper::title('MailMerger', 'envelope');
        ToolbarHelper::preferences('com_mailmerger'); // <-- δείχνει το Options
    }

}
