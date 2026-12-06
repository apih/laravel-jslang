<?php

namespace Apih\JsLang;

use Illuminate\Filesystem\Filesystem;

class JsLang
{
    protected Filesystem $filesystem;
    protected array $paths;
    protected array|null $hashes = null;

    /**
     * Create a new instance.
     */
    public function __construct(Filesystem $filesystem)
    {
        $paths = [
            base_path('vendor/laravel/framework/src/Illuminate/Translation/lang'),
            app()->langPath(),
        ];

        if (version_compare(app()->version(), '10', '<')) {
            array_shift($paths);
        }

        $this->filesystem = $filesystem;
        $this->paths = $paths;
    }

    /**
     * Get the contents of the localization messages by locale and type.
     */
    public function getContents(string $locale, string $type, bool $minify = false): string
    {
        $namespace = trim(config('jslang.namespace'), '.') . ".{$locale}.{$type}";

        if ($type === 'short') {
            $contents = [];

            foreach ($this->paths as $path) {
                $directory = "{$path}/{$locale}";

                if ($this->filesystem->missing($directory)) {
                    continue;
                }

                $files = $this->filesystem->files($directory);

                foreach ($files as $file) {
                    $key = basename($file, '.php');

                    if (!array_key_exists($key, $contents)) {
                        $contents[$key] = [];
                    }

                    $contents[$key] = array_replace_recursive($contents[$key], include $file);
                }
            }
        } elseif ($type === 'long') {
            $contents = [];

            if ($locale !== 'en') {
                foreach ($this->paths as $path) {
                    $filepath = "{$path}/{$locale}.json";

                    if ($this->filesystem->exists($filepath)) {
                        $contents = array_merge($contents, json_decode($this->filesystem->get($filepath), true));
                    }

                    foreach ($contents as $key => $value) {
                        if ($key === $value) {
                            unset($contents[$key]);
                        }
                    }
                }
            }
        } elseif ($type === 'all') {
            return $this->getContents($locale, 'short', $minify) . PHP_EOL . $this->getContents($locale, 'long', $minify);
        }

        $keys = explode('.', $namespace);
        $lastIndex = count($keys) - 1;
        $space = $minify ? '' : ' ';
        $target = 'window';
        $prefix = '';

        foreach ($keys as $index => $key) {
            // Use bracket notation so keys like "en-US" produce valid JavaScript
            $target .= '[' . json_encode($key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ']';

            if ($index === $lastIndex) {
                $prefix .= "{$target}{$space}={$space}";
            } else {
                $prefix .= "{$target}{$space}={$space}{$target}{$space}||{$space}{};{$space}";
            }
        }

        $contents = $prefix . json_encode($contents, ($minify ? 0 : JSON_PRETTY_PRINT) | JSON_FORCE_OBJECT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';';

        return $contents;
    }

    /**
     * Get the URL for the JavaScript language localization file by locale and type.
     */
    public function getUrl(string $locale, string $type, bool $absolute = true): string
    {
        $hash = $this->getHash($locale, $type);
        $any = $hash === null ? '' : ".{$hash}";

        return route(config('jslang.route_name'), ['locale' => $locale, 'type' => $type, 'any' => $any], $absolute);
    }

    /**
     * Get the hash of the generated file by locale and type, if any.
     */
    public function getHash(string $locale, string $type): string|null
    {
        if ($this->hashes === null) {
            $file = $this->publicLangPath('hashes.json');
            $hashes = $this->filesystem->exists($file) ? json_decode($this->filesystem->get($file), true) : null;

            $this->hashes = is_array($hashes) ? $hashes : [];
        }

        $hash = $this->hashes["{$locale}.{$type}"] ?? null;

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    /**
     * Forget the loaded hashes.
     */
    public function forgetHashes(): void
    {
        $this->hashes = null;
    }

    /**
     * Get the cache key for the runtime generated contents, versioned by the current hash.
     */
    public function cacheKey(string $locale, string $type): string
    {
        return rtrim("jslang-{$locale}-{$type}-" . $this->getHash($locale, $type), '-');
    }

    /**
     * Get the path to the public language directory.
     */
    public function publicLangPath(string $path = ''): string
    {
        return public_path(config('jslang.public_lang_dir') . DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR));
    }
}
