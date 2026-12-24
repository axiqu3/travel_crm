<?php
function ocr_command_exists($command) {
    if (file_exists($command) && !is_dir($command)) {
        return true;
    }
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (in_array('exec', $disabled, true)) {
        return false;
    }
    $check = stripos(PHP_OS, 'WIN') === 0 ? 'where ' : 'command -v ';
    $output = [];
    $code = 1;
    @exec($check . escapeshellarg($command), $output, $code);
    return $code === 0;
}

function find_ocr_command($commands) {
    foreach ($commands as $command) {
        if (ocr_command_exists($command)) {
            return $command;
        }
    }
    return null;
}

$pdftotext = find_ocr_command([
    'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe',
    'C:\\Program Files\\poppler\\Library\\bin\\pdftotext.exe',
    'C:\\Program Files\\poppler\\bin\\pdftotext.exe',
    'pdftotext'
]);

if (!$pdftotext) {
    die("pdftotext binary not found!\n");
}

echo "Using pdftotext: " . $pdftotext . "\n";

$dirs = [
    __DIR__ . '/../uploads/tickets',
    __DIR__ . '/../uploads/whatsapp_media'
];

foreach ($dirs as $dir) {
    if (!file_exists($dir)) continue;
    $files = scandir($dir);
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) !== 'pdf') continue;
        $path = $dir . '/' . $file;
        $txt_file = tempnam(sys_get_temp_dir(), 'pdf_txt');
        $cmd = '"' . $pdftotext . '" -layout "' . realpath($path) . '" "' . $txt_file . '"';
        $output = [];
        $code = 0;
        @exec($cmd . " 2>&1", $output, $code);
        if (file_exists($txt_file)) {
            $content = file_get_contents($txt_file);
            @unlink($txt_file);
            if (stripos($content, 'CIRCLE') !== false || stripos($content, 'Rome') !== false || stripos($content, 'BEUEA') !== false) {
                echo "Found in: " . $path . "\n";
                echo "First 500 chars:\n" . substr($content, 0, 500) . "\n\n";
            }
        }
    }
}
echo "Done searching.\n";
