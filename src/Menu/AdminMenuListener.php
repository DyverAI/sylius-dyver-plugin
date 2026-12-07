<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Menu;

use Sylius\Bundle\UiBundle\Menu\Event\MenuBuilderEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: 'sylius.menu.admin.main')]
final class AdminMenuListener
{
    public function __invoke(MenuBuilderEvent $event): void
    {
        $configuration = $event->getMenu()->getChild('configuration');
        $configuration?->addChild('dyver', ['route' => 'dyver_sylius_dyver_admin_connection'])->setLabel('dyver_sylius_dyver.ui.dyver');
    }
}
