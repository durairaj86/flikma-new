<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Website\ContactController;

/*
|--------------------------------------------------------------------------
| Marketing Website
|--------------------------------------------------------------------------
| Registered once per marketing domain from routes/web.php. The `$page`
| variable drives SEO/schema behaviour inside website.layout.
|
*/
// Pages for search engines (the software itself is kept out by the NoIndexSoftware middleware).
Route::get('/sitemap.xml', function () {
    $pages = ['home' => ['/', '1.0'], 'features' => ['/features', '0.9'], 'services' => ['/services', '0.8'], 'products' => ['/products', '0.8'],
        'why-flikma' => ['/why-flikma', '0.7'], 'pricing' => ['/pricing', '0.8'], 'documentation' => ['/documentation', '0.6'],
        'about' => ['/about', '0.5'], 'contact' => ['/contact', '0.6']];
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($pages as $key => [$path, $priority]) {
        $view = resource_path('views/website/' . ($key === 'home' ? 'home' : $key) . '.blade.php');
        $xml .= '  <url><loc>' . e(url($path)) . '</loc><lastmod>' . date('Y-m-d', @filemtime($view) ?: time()) . '</lastmod><priority>' . $priority . "</priority></url>\n";
    }

    return response($xml . '</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('website.sitemap');

Route::name('website.')->group(function () {
    Route::view('/', 'website.home', ['page' => 'home'])->name('home');
    Route::view('/features', 'website.features', ['page' => 'features'])->name('features');
    Route::view('/services', 'website.services', ['page' => 'services'])->name('services');
    Route::view('/products', 'website.products', ['page' => 'products'])->name('products');
    Route::view('/why-flikma', 'website.why-flikma', ['page' => 'why-flikma'])->name('why-flikma');
    Route::view('/pricing', 'website.pricing', ['page' => 'pricing'])->name('pricing');
    Route::view('/documentation', 'website.documentation', ['page' => 'documentation'])->name('documentation');
    Route::view('/about', 'website.about', ['page' => 'about'])->name('about');
    Route::get('/contact', [ContactController::class, 'show'])->name('contact');
    Route::post('/contact', [ContactController::class, 'store'])->middleware('bot.guard:contact')->name('contact.submit');
    Route::post('/chat/lead', [ContactController::class, 'chatLead'])->middleware('throttle:10,1')->name('chat.lead');
});
