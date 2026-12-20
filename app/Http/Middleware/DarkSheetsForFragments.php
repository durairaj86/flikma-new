<?php

namespace App\Http\Middleware;

use App\Support\DarkTheme;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Drawers, modals and tabs are HTML fragments loaded by ajax: their own <style> blocks arrive with them, so the dark rules of the
 * views they rendered must arrive with them too (the page <head> only knows the views of the first request).
 */
class DarkSheetsForFragments
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!$request->ajax() || $request->isMethod('HEAD') || $response->getStatusCode() !== 200) {
            return $response;
        }
        if (!str_contains((string) $response->headers->get('Content-Type'), 'text/html') || $response instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            return $response;
        }
        $html = (string) $response->getContent();
        if ($html === '' || preg_match('/^\s*(<!doctype|<html)/i', $html)) {
            return $response;
        }
        $links = '';
        foreach (DarkTheme::sheets() as $sheet) {
            $links .= '<link rel="stylesheet" href="' . e(asset('css/dark/' . $sheet)) . '">';
        }
        if ($links !== '') {
            $response->setContent($html . $links);
        }

        return $response;
    }
}
