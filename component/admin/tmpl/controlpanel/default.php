<?php
defined('_JEXEC') or die;

use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Language\Text;

/** @var \SuperSoft\Component\MailMerger\Administrator\View\Controlpanel\HtmlView $this */

ToolbarHelper::title('MailMerger', 'envelope');
?>
<div class="container">
  <h2><?php echo Text::_('COM_MAILMERGER_BACKEND_TITLE'); ?></h2>
  <p><?php echo Text::_('COM_MAILMERGER_BACKEND_HINT_OPTIONS'); ?></p>
</div>
