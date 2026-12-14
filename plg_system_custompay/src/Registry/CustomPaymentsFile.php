<?php
namespace CustomPay\Plugin\System\CustomPay\Registry;

\defined('_JEXEC') or die;

final class CustomPaymentsFile
{
    public static function path(): string
    {
        return JPATH_ROOT . '/media/com_gridbox/admin/json/custom-payments.json';
    }

    public static function ensure(string $type, string $title, string $class, string $plugin): void
    {
        $data = self::read();
        if ($data === null) {
            return;
        }

        $entry = (object) ['title' => $title, 'class' => $class, 'plugin' => $plugin];
        if (isset($data->$type) && $data->$type == $entry) {
            return;
        }

        $data->$type = $entry;
        self::write($data);
    }

    public static function remove(string $type): void
    {
        $data = self::read();
        if ($data === null || !isset($data->$type)) {
            return;
        }

        unset($data->$type);
        self::write($data);
    }

    private static function read(): ?object
    {
        $file = self::path();
        if (!is_file($file)) {
            return new \stdClass();
        }

        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }

        flock($handle, LOCK_SH);
        $contents = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        if ($contents === false) {
            return null;
        }
        if (trim($contents) === '') {
            return new \stdClass();
        }

        $json = json_decode($contents);

        return is_object($json) ? $json : null;
    }

    private static function write(object $data): void
    {
        $dir = dirname(self::path());

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(
            self::path(),
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }
}
