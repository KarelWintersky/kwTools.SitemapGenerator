<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class ConfigLoader
{
    public static function load(string $file): Config
    {
        if (!is_file($file)) {
            throw new ConfigException("Config file not found: {$file}");
        }

        if (!is_readable($file)) {
            throw new ConfigException("Config file not readable: {$file}");
        }

        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'ini') {
            $raw = IniConfigAdapter::load($file);
        } else {
            try {
                $raw = Yaml::parseFile($file, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
            } catch (ParseException $e) {
                throw new ConfigException("Unable to parse YAML config `{$file}`: {$e->getMessage()}", 0, $e);
            }
        }

        if (!is_array($raw) || $raw === []) {
            throw new ConfigException("Config file `{$file}` is empty");
        }

        $validator = new ConfigValidator();
        $validator->validate($raw);

        $global = GlobalSettings::fromArray($raw, $file);
        $database = isset($raw['database']) ? DatabaseSettings::fromArray($raw['database']) : null;

        $sections = [];
        foreach ($raw['sections'] as $name => $sectionRaw) {
            $sections[] = Section::fromArray((string)$name, $sectionRaw);
        }

        return new Config(
            global: $global,
            database: $database,
            sections: $sections,
            configDir: dirname($file),
            configPath: $file,
            validationWarnings: $validator->getWarnings(),
        );
    }
}
