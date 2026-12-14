<?php
\defined('_JEXEC') or die;

use CustomPay\Plugin\System\CustomPay\Registry\CustomPaymentsFile;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(InstallerScriptInterface::class, new class () implements InstallerScriptInterface {
            private const TYPE = 'custompay';
            private const TITLE = 'CustomPay';
            private const CLASS_NAME = 'CustomPay\\Plugin\\System\\CustomPay\\Payments\\CustomPay';
            private const PLUGIN = 'system/custompay';

            public function install(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function update(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function preflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function postflight(string $type, InstallerAdapter $adapter): bool
            {
                if ($type !== 'install' && $type !== 'update' && $type !== 'discover_install') {
                    return true;
                }

                $this->loadRegistry();
                CustomPaymentsFile::ensure(self::TYPE, self::TITLE, self::CLASS_NAME, self::PLUGIN);

                return true;
            }

            public function uninstall(InstallerAdapter $adapter): bool
            {
                $this->loadRegistry();
                CustomPaymentsFile::remove(self::TYPE);

                return true;
            }

            private function loadRegistry(): void
            {
                require_once JPATH_PLUGINS . '/system/custompay/src/Registry/CustomPaymentsFile.php';
            }
        });
    }
};
