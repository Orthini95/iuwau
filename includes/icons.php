<?php
/**
 * icons.php — Icônes Font Awesome Free (hébergées localement, aucun JavaScript).
 * Utilisation : <?= icon('home') ?>
 */
function icon(string $nom, string $classe = ''): string
{
    static $fa = [
        'home' => 'house',
        'info' => 'circle-info',
        'award' => 'award',
        'mail' => 'envelope',
        'user-plus' => 'user-plus',
        'user' => 'user',
        'users' => 'users',
        'book' => 'book-open',
        'calendar' => 'calendar-days',
        'card' => 'credit-card',
        'bell' => 'bell',
        'grid' => 'table-cells-large',
        'check' => 'check',
        'check-sq' => 'square-check',
        'file' => 'file-lines',
        'sliders' => 'sliders',
        'log-out' => 'right-from-bracket',
        'chat' => 'comments',
        'pin' => 'location-dot',
        'phone' => 'phone',
        'download' => 'download',
        'plus' => 'plus',
        'trash' => 'trash',
        'edit' => 'pen-to-square',
        'layers' => 'layer-group',
        'briefcase' => 'briefcase',
        'shield' => 'shield-halved',
        'cap' => 'graduation-cap',
        'clock' => 'clock',
        'lock' => 'lock',
        'arrow' => 'arrow-right',
        'star' => 'star',
        'x' => 'xmark',
        'inbox' => 'inbox',
        'globe' => 'globe',
        'wallet' => 'wallet',
        'building' => 'building',
        'qr' => 'qrcode',
        'camera' => 'camera',
        'pen' => 'pen',
        'eye' => 'eye',
        'eye-slash' => 'eye-slash',
        'shield-check' => 'shield-halved',
        'alert' => 'triangle-exclamation',
        'search' => 'magnifying-glass',
        'upload' => 'upload',
        'image' => 'image',
        'key' => 'key',
        'chevron-l' => 'chevron-left',
        'chevron-r' => 'chevron-right',
        'refresh' => 'rotate',
    ];
    $c = $fa[$nom] ?? 'circle-info';
    return '<i class="ico fa-solid fa-' . $c . ($classe !== '' ? ' ' . e($classe) : '') . '" aria-hidden="true"></i>';
}
