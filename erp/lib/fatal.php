<?php
/**
 * Last-resort error reporting.
 *
 * Shared hosts (InfinityFree included) turn off display_errors, so any fatal
 * error becomes a blank "HTTP ERROR 500" page with no clue in it. These
 * handlers render the actual message — plus the file and line — instead, so a
 * broken configuration is a readable page and not a dead end.
 *
 * Deliberately dependency-free and written in old syntax: it has to parse and
 * run on whatever PHP the host actually has, even when the rest of the app
 * cannot.
 */

if (!function_exists('nc_error_html')) {
    function nc_error_html($title, $detail, $where = '')
    {
        if (!headers_sent()) {
            @header('Content-Type: text/html; charset=utf-8');
            @header('Cache-Control: no-store');
        }
        $app = defined('APP_NAME') ? APP_NAME : 'Application';
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $d = htmlspecialchars($detail, ENT_QUOTES, 'UTF-8');
        $w = htmlspecialchars($where, ENT_QUOTES, 'UTF-8');
        $php = htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $t . ' — ' . htmlspecialchars($app, ENT_QUOTES, 'UTF-8') . '</title>'
            . '<style>body{margin:0;background:#F9F9F9;color:#222;'
            . 'font:16px/1.6 "Helvetica Neue",Helvetica,Arial,sans-serif}'
            . 'main{max-width:760px;margin:0 auto;padding:56px 24px}'
            . 'h1{font-size:1.5rem;margin:0 0 6px}.kick{font-family:Consolas,monospace;'
            . 'font-size:.72rem;letter-spacing:.18em;color:#808080;margin-bottom:20px}'
            . '.box{background:#FCFCFC;border:1px solid #D9D9D9;border-radius:8px;'
            . 'padding:16px 18px;margin:18px 0;box-shadow:0 2px 12px rgba(0,0,0,.06)}'
            . '.msg{font-family:Consolas,monospace;font-size:.85rem;word-break:break-word;'
            . 'color:#C0564F;white-space:pre-wrap}'
            . 'code{font-family:Consolas,monospace;font-size:.85rem}'
            . 'ul{padding-left:18px}li{margin-bottom:8px}'
            . 'a{color:#2F6FB8}p.note{color:#808080;font-size:.8rem}</style></head><body><main>'
            . '<div class="kick">RUNTIME DIAGNOSTIC · ' . $php . '</div>'
            . '<h1>' . $t . '</h1>'
            . '<div class="box"><div class="msg">' . $d . '</div>'
            . ($w !== '' ? '<p class="note">at <code>' . $w . '</code></p>' : '')
            . '</div>'
            . '<p>This page replaces the host\'s blank 500 so the cause is visible. Nothing was written to the database.</p>'
            . '<ul>'
            . '<li>Run <a href="' . (defined('BASE_URL') ? htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') : '') . '/diag.php">diag.php</a> — it reports the PHP version, extensions and database reachability.</li>'
            . '<li>If the message mentions <code>pdo_mysql</code>, <code>Class "PDO"</code> or a PHP version, fix that first.</li>'
            . '<li>Database credentials come from <code>config.local.php</code> (copy <code>config.local.example.php</code>) or the <code>DB_*</code> environment variables.</li>'
            . '</ul>'
            . '</body></html>';
    }
}

if (!function_exists('nc_install_error_handlers')) {
    function nc_install_error_handlers()
    {
        // Uncaught exceptions and Errors (TypeError, Class not found, ...).
        set_exception_handler(function ($e) {
            if (!headers_sent()) {
                http_response_code(500);
            }
            $where = '';
            if (method_exists($e, 'getFile')) {
                $where = str_replace(defined('APP_ROOT') ? APP_ROOT : '', '', $e->getFile())
                    . ':' . $e->getLine();
                $where = ltrim($where, '/\\');
            }
            nc_error_html('Something went wrong', $e->getMessage(), $where);
        });

        // True fatals (parse/compile/OOM) never reach the handler above.
        register_shutdown_function(function () {
            $err = error_get_last();
            if (!$err) {
                return;
            }
            $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;
            if (!(isset($err['type']) && ($err['type'] & $fatal))) {
                return;
            }
            if (!headers_sent()) {
                http_response_code(500);
            }
            $where = (isset($err['file']) ? basename(dirname($err['file'])) . '/' . basename($err['file']) : '');
            if (isset($err['line'])) {
                $where .= ':' . $err['line'];
            }
            nc_error_html('Fatal error', $err['message'], $where);
        });
    }
}
