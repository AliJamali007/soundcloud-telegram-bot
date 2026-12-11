<?php

class Lang
{
    protected static $defaultLang = 'en';
    protected static $loadedLangs = [];

    public static function set($lang)
    {
        self::$defaultLang = $lang;
    }

    protected static function load($lang)
    {
        if (!isset(self::$loadedLangs[$lang])) {
            $file = __DIR__ . "/{$lang}.php";
            self::$loadedLangs[$lang] = file_exists($file) ? include $file : [];
        }
    }

    public static function get($key, $lang = null, $replacements = [])
    {
        $lang = $lang ?? self::$defaultLang;

        self::load($lang);

        $text = self::$loadedLangs[$lang][$key] ?? $key;

        foreach ($replacements as $placeholder => $value) {
            $text = str_replace(':' . $placeholder, $value, $text);
        }

        return $text;
    }
}
