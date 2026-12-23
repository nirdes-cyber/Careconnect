<?php
declare(strict_types=1);

/**
 * CareConnect Lightweight EN / नेपाली (Nepali) i18n Dictionary
 * Zero dependencies — persists preference in session + 1-year cookie.
 */

if (!function_exists('cc_lang')) {
    function cc_lang(): string
    {
        if (!empty($_SESSION['cc_lang']) && in_array($_SESSION['cc_lang'], ['en', 'ne'], true)) {
            return (string)$_SESSION['cc_lang'];
        }
        if (!empty($_COOKIE['careconnect_lang']) && in_array($_COOKIE['careconnect_lang'], ['en', 'ne'], true)) {
            $_SESSION['cc_lang'] = (string)$_COOKIE['careconnect_lang'];
            return (string)$_COOKIE['careconnect_lang'];
        }
        return 'en';
    }
}

if (!function_exists('cc_set_lang')) {
    function cc_set_lang(string $lang): void
    {
        $clean = ($lang === 'ne') ? 'ne' : 'en';
        $_SESSION['cc_lang'] = $clean;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie('careconnect_lang', $clean, [
                'expires'  => time() + 31536000,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => SESSION_SECURE_COOKIE || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            ]);
        }
    }
}

if (!function_exists('t')) {
    function t(string $key, ?string $fallback = null): string
    {
        static $dict = [
            'ne' => [
                'Dashboard'          => 'ड्यासबोर्ड',
                'Create Post'        => 'नयाँ पोस्ट',
                'My Posts'           => 'मेरा पोस्टहरू',
                'Replies'            => 'जवाफहरू',
                'Messages'           => 'सन्देशहरू',
                'Appointments'       => 'अपोइन्टमेन्टहरू',
                'My Reports'         => 'मेरा रिपोर्टहरू',
                'Patient Reports'    => 'बिरामी रिपोर्टहरू',
                'Payments'           => 'भुक्तानी',
                'Earnings'           => 'आम्दानी',
                'Notifications'      => 'सूचनाहरू',
                'My Profile'         => 'मेरो प्रोफाइल',
                'Profile'            => 'प्रोफाइल',
                'Settings'           => 'सेटिङहरू',
                'Logout'             => 'लगआउट',
                'Anonymous Posts'    => 'बेनामी पोस्टहरू',
                'My Replies'         => 'मेरा जवाफहरू',
                'Organizations'      => 'संस्थाहरू',
                'Watchlist'          => 'निगरानी सूची',
                'Users'              => 'प्रयोगकर्ताहरू',
                'Psychologists'      => 'मनोविज्ञहरू',
                'Posts & Moderation' => 'पोस्ट र मोडरेशन',
                'Reports'            => 'रिपोर्टहरू',
                'Support Space'      => 'सहयोग क्षेत्र',
                'Clinical Portal'    => 'क्लिनिकल पोर्टल',
                'Management'         => 'व्यवस्थापन',
                'Account'            => 'खाता',
                'System'             => 'प्रणाली',
                'Toggle sidebar'     => 'साइडबार खोल्नु/बन्द',
                'Language'           => 'भाषा छान्नुहोस्',
                'Save Language'      => 'भाषा सुरक्षित गर्नुहोस्',
                'Privacy'            => 'गोपनीयता',
                'Terms'              => 'सर्तहरू',
                'Contact'            => 'सम्पर्क',
                'Public Site'        => 'मुख्य वेबसाइट',
                'Health'             => 'सिस्टम स्वास्थ्य',
                'Partner Centers'    => 'साझेदार संस्थाहरू',
                'Inquiries'          => 'सोधपुछहरू',
                'Announcements'      => 'सूचना र शिविर',
                'Org Profile'        => 'संस्थाको प्रोफाइल',
                'Public Page'        => 'सार्वजनिक पेज',
            ],
        ];
        $lang = cc_lang();
        if ($lang === 'ne' && isset($dict['ne'][$key])) {
            return $dict['ne'][$key];
        }
        return $fallback ?? $key;
    }
}

if (!function_exists('render_language_card')) {
    function render_language_card(): string
    {
        $cur = cc_lang();
        $action = e(url('public/set-lang.php'));
        $csrf = csrf_field();
        $enSel = $cur === 'en' ? 'selected' : '';
        $neSel = $cur === 'ne' ? 'selected' : '';
        $label = e(t('Language', 'Language / भाषा'));
        $btn = e(t('Save Language', 'Save Language'));
        $hint = $cur === 'ne'
            ? 'अंग्रेजी (English) वा नेपाली (Nepali) भाषा रोज्नुहोस्।'
            : 'Choose your preferred portal language (English or नेपाली).';

        return <<<HTML
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header" style="margin-bottom:12px;">
                <h3><i class="bi bi-translate"></i> {$label}</h3>
                <span class="cc-badge cc-badge-anon">{$cur}</span>
            </div>
            <p style="font-size:0.86rem;color:var(--cc-muted);margin:0 0 12px;">{$hint}</p>
            <form method="POST" action="{$action}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                {$csrf}
                <select name="lang" style="flex:1;min-width:190px;padding:10px 12px;border-radius:10px;border:1px solid var(--cc-border);background:var(--cc-surface-soft);color:var(--cc-text);font-family:inherit;">
                    <option value="en" {$enSel}>English (EN)</option>
                    <option value="ne" {$neSel}>नेपाली (Nepali)</option>
                </select>
                <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-check2-circle"></i> {$btn}</button>
            </form>
        </div>
HTML;
    }
}
