<?php
require_once __DIR__ . '/session_bootstrap.php';
td_start_session();

$current_script = $_SERVER['SCRIPT_NAME'];
$prefix = "";
$base_url = "/";
$is_admin = false;
$is_user = false;

if (stripos($current_script, '/admin_page/') !== false) {
    $is_admin = true;
    $parts = preg_split('~/admin_page/~i', $current_script);
    $subpath = $parts[1];
    $base_url = $parts[0] . "/";
    $depth = substr_count($subpath, '/');
    $prefix = str_repeat('../', $depth);
} elseif (stripos($current_script, '/user_page/') !== false) {
    $is_user = true;
    $parts = preg_split('~/user_page/~i', $current_script);
    $subpath = $parts[1];
    $base_url = $parts[0] . "/";
    $depth = substr_count($subpath, '/');
    $prefix = str_repeat('../', $depth);
}

$current_relative_path = ltrim(str_replace('\\', '/', $subpath ?? basename($current_script)), '/');

$icons = [
    'master' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75" /></svg>',
    'customers' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.97 5.97 0 00-.75-2.985m-.008-3.225A9.01 9.01 0 0112 15a9.01 9.01 0 01-5.242-1.67M12 15a9.01 9.01 0 00-5.242-1.67M3 18.72A9.094 9.094 0 016.742 18.2M6.742 18.2a5.97 5.97 0 01-.75-2.985M6.742 18.2a5.97 5.97 0 00.75-2.985m-5.992 3.5l.002.031c0 .225.011.447.037.666A11.944 11.944 0 0012 21c2.17 0 4.207-.576-5.963-1.584A6.06 6.06 0 0018 18.72m-12 0a5.97 5.97 0 00.75-2.985m-.008-3.225A9.01 9.01 0 0112 15m0 0c-2.9 0-5.4.75-7.42 2.03M12 15c2.9 0 5.4.75 7.42 2.03M12 9a3 3 0 110-6 3 3 0 010 6zm0 0a3 3 0 100-6 3 3 0 000 6z" /></svg>',
    'tasks' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>',
    'activity' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
    'enquiry' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 9.75a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>',
    'logout' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" /></svg>',
    'import' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" /></svg>',
    'reports' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6a7.5 7.5 0 107.5 7.5h-7.5V6z" /><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 10.5H21A7.5 7.5 0 0013.5 3v7.5z" /></svg>',
];

$chevron = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" width="12" height="12"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>';

$query_string = $_SERVER['QUERY_STRING'] ?? '';
parse_str($query_string, $query_params);

if (!function_exists('check_url_active')) {
    function check_url_active($item_url, $current_relative_path, $query_params, $extra_paths = []) {
        $parsed = parse_url($item_url);
        $item_path = ltrim(str_replace('\\', '/', $parsed['path'] ?? ''), '/');
        $item_query = $parsed['query'] ?? '';

        if ($item_path === 'enquiry/list.php' && strpos($current_relative_path, 'enquiry/') === 0) {
            return true;
        }

        $matches_path = ($current_relative_path === $item_path) || in_array($current_relative_path, $extra_paths, true);
        if (!$matches_path) {
            return false;
        }

        if ($item_query !== '') {
            parse_str($item_query, $item_q_params);
            foreach ($item_q_params as $k => $v) {
                if (($query_params[$k] ?? '') !== $v) {
                    return false;
                }
            }
        } else {
            if (!empty($query_params['customer_type']) || !empty($query_params['source']) || !empty($query_params['filter_source'])) {
                return false;
            }
        }
        return true;
    }
}

$primary_menu = [
    ['type' => 'link', 'text' => 'New sale', 'url' => 'bookings/add.php', 'icon' => ''],
    ['type' => 'link', 'text' => 'Entries', 'url' => 'bookings/list.php', 'icon' => '', 'extra_paths' => ['bookings/view.php']],
    ['type' => 'link', 'text' => 'Collections', 'url' => 'collections/index.php', 'icon' => ''],
    ['type' => 'link', 'text' => 'Cash book', 'url' => 'cash_book/index.php', 'icon' => ''],
    ['type' => 'link', 'text' => 'Dashboard', 'url' => 'dashboard.php', 'icon' => ''],
];
if ($is_admin) {
    $primary_menu[] = ['type' => 'link', 'text' => 'Clients', 'url' => 'parties/index.php', 'icon' => ''];
    $primary_menu[] = ['type' => 'link', 'text' => 'Users', 'url' => 'users/index.php', 'icon' => ''];
} elseif ($is_user && strtolower(trim((string) ($_SESSION['user_role'] ?? ''))) === 'agent') {
    $primary_menu[] = ['type' => 'link', 'text' => 'Staff', 'url' => 'staff/index.php', 'icon' => ''];
}

require_once __DIR__ . '/company_branding.php';

$logout_item = ['type' => 'link', 'text' => 'Logout', 'url' => $base_url . 'login.php?logout=1', 'icon' => 'logout', 'class' => 'logout'];
$user_branding = td_get_user_branding($db ?? null, $_SESSION['user_id'] ?? 0);
$brand_title = $user_branding['company_name'] !== ''
    ? $user_branding['company_name']
    : ((defined('COMPANY_NAME') && COMPANY_NAME !== 'Travel CRM' && trim(COMPANY_NAME) !== '') ? COMPANY_NAME : 'Travel Desk');
$brand_logo_url = $user_branding['company_logo'] !== ''
    ? $base_url . $user_branding['company_logo']
    : '';

$render_sidebar_item = function($item, $is_primary = false) use ($current_relative_path, $query_params, $prefix, $icons, $chevron) {
    if ($item['type'] === 'link') {
        $active = check_url_active($item['url'], $current_relative_path, $query_params, $item['extra_paths'] ?? []);
        $active_class = $active ? ' active' : '';
        $primary_class = $is_primary ? ' nav-primary-item' : '';
        $custom_class = isset($item['class']) ? ' ' . $item['class'] : '';
        $icon_html = (!empty($item['icon']) && isset($icons[$item['icon']]))
            ? '<span class="nav-icon">' . $icons[$item['icon']] . '</span>'
            : '';
        $href = (strpos($item['url'], '/') === 0 ? '' : $prefix) . $item['url'];
        echo '<a href="' . htmlspecialchars($href) . '" class="nav-item' . $primary_class . $active_class . $custom_class . '">'
            . $icon_html
            . '<span class="nav-text">' . htmlspecialchars($item['text']) . '</span>'
            . '</a>';
        return;
    }

    if ($item['type'] === 'dropdown') {
        $children_html = '';
        $any_active = $item['route_active'];
        foreach ($item['children'] as $child) {
            $child_active = check_url_active($child['url'], $current_relative_path, $query_params);
            if ($child_active) {
                $any_active = true;
            }
            $child_active_class = $child_active ? ' active' : '';
            $child_href = (strpos($child['url'], '/') === 0 ? '' : $prefix) . $child['url'];
            $child_icon = (!empty($child['icon']) && isset($icons[$child['icon']]))
                ? '<span class="nav-icon">' . $icons[$child['icon']] . '</span>'
                : '';
            $children_html .= '<a href="' . htmlspecialchars($child_href) . '" class="nav-subitem' . $child_active_class . '">'
                . $child_icon
                . '<span class="nav-text">' . htmlspecialchars($child['text']) . '</span>'
                . '</a>';
        }
        $open_class = $any_active ? ' open' : '';
        $parent_active_class = $any_active ? ' parent-active' : '';
        $style = $any_active ? ' style="max-height: none;"' : '';
        $icon_html = (!empty($item['icon']) && isset($icons[$item['icon']]))
            ? '<span class="nav-icon">' . $icons[$item['icon']] . '</span>'
            : '';
        echo '<div class="nav-dropdown' . $open_class . '" data-route-active="' . ($any_active ? 'true' : 'false') . '">'
            . '<button type="button" class="nav-dropdown-btn' . $parent_active_class . '">'
            . $icon_html
            . '<span class="nav-text">' . htmlspecialchars($item['text']) . '</span>'
            . '<span class="nav-arrow">' . $chevron . '</span>'
            . '</button>'
            . '<div class="nav-dropdown-content"' . $style . '>' . $children_html . '</div>'
            . '</div>';
    }
};
?>
<div class="sidebar sidebar-modern locked">
    <a class="logo<?= $brand_logo_url !== '' ? ' has-company-logo' : '' ?>" href="<?= $prefix . 'dashboard.php' ?>" style="display:flex;align-items:center;gap:10px;">
        <?php if ($brand_logo_url !== ''): ?>
            <img src="<?= htmlspecialchars($brand_logo_url) ?>" alt="<?= htmlspecialchars($brand_title) ?>" class="sidebar-company-logo" style="width:32px;height:32px;object-fit:contain;border-radius:7px;background:#ffffff;padding:2px;flex-shrink:0;">
        <?php endif; ?>
        <span class="logo-text"><?= htmlspecialchars($brand_title) ?></span>
    </a>
    <div class="sidebar-primary-group">
        <?php foreach ($primary_menu as $item) { $render_sidebar_item($item, true); } ?>
    </div>
    <?php $render_sidebar_item($logout_item, false); ?>
</div>
<script>
(() => {
    if (window.__crmSuccessAutoHideInitialized) return;
    window.__crmSuccessAutoHideInitialized = true;

    const initializeSuccessAutoHide = () => {
        const schedule = element => {
            if (!(element instanceof HTMLElement) || element.dataset.autoHideScheduled === '1') return;

            const text = element.textContent.trim();
            const explicitSuccess = element.matches(
                '[data-auto-hide="1"], .booking-alert.is-success, .profile-alert.is-success, .alert-success, .alert.is-success, .td-alert.success'
            );
            const simpleSuccessMessage =
                ['DIV', 'P', 'SECTION'].includes(element.tagName) &&
                element.children.length <= 3 &&
                text.length > 0 &&
                text.length <= 300 &&
                /\bsuccess(?:ful(?:ly)?)?\b/i.test(text);
            const errorOrWarning =
                element.matches('[data-auto-hide="0"], .is-error, .alert-error, .error, .warning, .is-warning, .td-alert.error') ||
                /\b(error|failed|warning|unable|could not)\b/i.test(text);

            if ((!explicitSuccess && !simpleSuccessMessage) || errorOrWarning) return;

            element.dataset.autoHideScheduled = '1';
            element.style.transition = 'opacity .3s ease, transform .3s ease';
            window.setTimeout(() => {
                if (!element.isConnected) return;
                element.style.opacity = '0';
                element.style.transform = 'translateY(-6px)';
                window.setTimeout(() => element.remove(), 300);
            }, 5000);
        };

        const scan = root => {
            if (!(root instanceof Element || root instanceof Document)) return;
            if (root instanceof Element) schedule(root);
            root.querySelectorAll(
                '[data-auto-hide], [role="alert"], .booking-alert, .profile-alert, .alert-success, .alert, .td-alert, div, p, section'
            ).forEach(schedule);
        };

        scan(document);
        const observer = new MutationObserver(mutations => {
            mutations.forEach(mutation => {
                mutation.addedNodes.forEach(node => {
                    if (node instanceof Element) scan(node);
                });
            });
        });
        observer.observe(document.body, {childList: true, subtree: true});
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeSuccessAutoHide, {once: true});
    } else {
        initializeSuccessAutoHide();
    }
})();
</script>
<script>
(() => {
    if (window.__crmSessionKeepAliveInitialized) return;
    window.__crmSessionKeepAliveInitialized = true;

    const pingUrl = <?= json_encode($base_url . 'includes/session_ping.php', JSON_UNESCAPED_SLASHES) ?>;
    const loginUrl = <?= json_encode($base_url . 'login.php', JSON_UNESCAPED_SLASHES) ?>;
    let lastPingAt = Date.now();
    let bannerEl = null;

    const hideSessionExpiredBanner = () => {
        if (bannerEl && bannerEl.parentNode) {
            bannerEl.remove();
        }
        bannerEl = null;
    };

    const showSessionExpiredBanner = (targetLoginUrl) => {
        const href = targetLoginUrl || loginUrl;
        if (bannerEl && bannerEl.isConnected) return;
        const mount = () => {
            if (!document.body || (bannerEl && bannerEl.isConnected)) return;
            bannerEl = document.createElement('div');
            bannerEl.id = 'crm-session-expired-banner';
            bannerEl.setAttribute('role', 'alert');
            bannerEl.style.cssText = 'position:fixed;top:14px;right:16px;z-index:99999;max-width:420px;background:#fef2f2;color:#991b1b;border:1px solid #fecaca;border-radius:10px;padding:12px 14px;box-shadow:0 10px 25px rgba(0,0,0,0.12);font-family:inherit;font-size:13px;line-height:1.45;display:flex;flex-direction:column;gap:8px;';
            bannerEl.innerHTML =
                '<div style="font-weight:700;">Session expired due to inactivity</div>' +
                '<div>Please sign in again (opens in a new tab so your current form data is kept), then click Check.</div>' +
                '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
                    '<a href="' + href.replace(/"/g, '&quot;') + '" target="_blank" rel="noopener" style="background:#dc2626;color:#fff;text-decoration:none;padding:6px 12px;border-radius:6px;font-weight:600;">Log in</a>' +
                    '<button type="button" data-action="recheck" style="background:#fff;color:#991b1b;border:1px solid #fca5a5;padding:6px 12px;border-radius:6px;font-weight:600;cursor:pointer;">Check session</button>' +
                '</div>';
            bannerEl.querySelector('[data-action="recheck"]').addEventListener('click', () => {
                pingSession(true);
            });
            document.body.appendChild(bannerEl);
        };
        if (document.body) {
            mount();
        } else {
            document.addEventListener('DOMContentLoaded', mount, {once: true});
        }
    };

    const rawFetch = typeof window.fetch === 'function' ? window.fetch.bind(window) : null;

    const pingSession = (force = false) => {
        if (!rawFetch) return;
        const now = Date.now();
        if (!force && (now - lastPingAt) < 55000) return;
        lastPingAt = now;
        rawFetch(pingUrl, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(res => {
            if (res.status === 401 || (res.redirected && res.url && res.url.indexOf('login.php') !== -1)) {
                showSessionExpiredBanner(loginUrl);
                return null;
            }
            return res.json().catch(() => null);
        })
        .then(data => {
            if (!data) return;
            if (data.ok) {
                hideSessionExpiredBanner();
            } else if (data.code === 'SESSION_EXPIRED') {
                showSessionExpiredBanner(data.login_url || loginUrl);
            }
        })
        .catch(() => {
            // Ignore transient network errors; next ping or action will retry
        });
    };

    if (rawFetch) {
        window.fetch = function(input, init) {
            let nextInit = init;
            const urlStr = typeof input === 'string' ? input : (input && input.url ? input.url : '');
            const isSameOrigin = !urlStr || urlStr.startsWith('/') || urlStr.startsWith('?') || !/^[a-z]+:/i.test(urlStr) || urlStr.startsWith(window.location.origin);

            if (isSameOrigin && !(input instanceof Request)) {
                nextInit = Object.assign({}, init || {});
                const headers = new Headers(nextInit.headers || {});
                if (!headers.has('X-Requested-With')) {
                    headers.set('X-Requested-With', 'XMLHttpRequest');
                }
                nextInit.headers = headers;
            }

            return rawFetch(input, nextInit).then(res => {
                if (isSameOrigin) {
                    if (res.status === 401) {
                        res.clone().json().then(data => {
                            if (data && data.code === 'SESSION_EXPIRED') {
                                showSessionExpiredBanner(data.login_url || loginUrl);
                            }
                        }).catch(() => {
                            showSessionExpiredBanner(loginUrl);
                        });
                    } else if (res.redirected && res.url && res.url.indexOf('login.php') !== -1) {
                        showSessionExpiredBanner(loginUrl);
                    }
                }
                return res;
            });
        };
    }

    // Keep session alive every 4 minutes and on tab resume/focus/reconnect
    window.setInterval(() => pingSession(true), 240000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            pingSession(false);
        }
    });
    window.addEventListener('focus', () => pingSession(false));
    window.addEventListener('online', () => pingSession(true));
})();
</script>
