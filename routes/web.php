<?php

use Apih\JsLang\JsLang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get(config('jslang.public_lang_dir') . '/{locale}/{type}{any?}.js', static function (Request $request, string $locale, string $type, string|null $any = null) {
    $isLocal = app()->isLocal();
    $jsLang = app(JsLang::class);

    $cacheDuration = $isLocal ? 3 : config('jslang.cache_duration');
    $content = cache()->remember($jsLang->cacheKey($locale, $type), $cacheDuration, static fn () => $jsLang->getContents($locale, $type, !$isLocal));

    // Cache long only when the URL carries the current hash
    $hash = $jsLang->getHash($locale, $type);
    $isCurrent = $hash !== null && ltrim($any ?? '', '.') === $hash;

    $response = response($content)->withHeaders([
        'Cache-Control' => $isCurrent ? "public, max-age={$cacheDuration}, s-maxage={$cacheDuration}, immutable" : 'public, no-cache',
        'Content-Type' => 'application/javascript; charset=utf-8',
    ]);

    $response->setEtag(hash(version_compare(PHP_VERSION, '8.1', '>=') ? 'xxh128' : 'md5', $content));
    $response->isNotModified($request);

    return $response;
})
    ->where([
        'locale' => implode('|', config('jslang.locales')),
        'type' => 'short|long|all',
        'any' => '.*',
    ])
    ->name(config('jslang.route_name'));
