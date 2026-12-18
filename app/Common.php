<?php

/**
 * The goal of this file is to allow developers a location
 * where they can overwrite core procedural functions and
 * replace them with their own. This file is loaded during
 * the bootstrap process and is called during the framework's
 * execution.
 *
 * This can be looked at as a `master helper` file that is
 * loaded early on, and may also contain additional functions
 * that you'd like to use throughout your entire application
 *
 * @see: https://codeigniter.com/user_guide/extending/common.html
 */

function queryValue(string $key, string $default = ''): string
{
    $value = service('request')->getGet($key);
    return is_string($value) ? trim($value) : $default;
}

function validDay(mixed $date): bool
{
    return is_string($date) && preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $date)
        && checkdate((int) substr($date, 5, 2), (int) substr($date, 8), (int) substr($date, 0, 4));
}

function gearPhoto(array $item): string
{
    $file = $item['image'] ?? '';
    if (!preg_match('~^(assets/images|uploads/equipment)/[\w.-]+\.(?:jpe?g|webp|png)$~iD', $file)
        || !is_file(FCPATH.$file)) {
        $index = array_search($item['category'], \App\Controllers\Shop::CATEGORIES, true);
        $file = 'assets/images/'.($index === false ? 'fallback' : 'gear-'.$index).'.svg';
    }
    return base_url($file);
}

function resultPage($query, int $size = 12): array
{
    $count = $query->countAllResults(false);
    $pages = max(1, (int) ceil($count / $size));
    $page = min($pages, max(1, (int) queryValue('page')));
    $rows = $query->limit($size, ($page - 1) * $size)->get()->getResultArray();
    return compact('count', 'pages', 'page', 'rows');
}
