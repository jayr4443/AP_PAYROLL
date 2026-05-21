<?php

/**
 * PhpSpreadsheet uses ZipArchive for .xlsx / .xlsm / .ods.
 * For .xlsx only, we fall back to Shuchkin\SimpleXLSX (needs zlib, not ext-zip).
 *
 * @param string      $filePath          Path on disk (may be phpXXXX.tmp with no extension).
 * @param string|null $logicalExtension  Original extension when $filePath has no reliable suffix.
 */
function ap_payroll_zip_ready_for_spreadsheet(string $filePath, ?string $logicalExtension = null): bool
{
    $ext = ap_payroll_spreadsheet_extension($filePath, $logicalExtension);

    if (!in_array($ext, ['xlsx', 'xlsm', 'ods'], true)) {
        return true;
    }

    return extension_loaded('zip') && class_exists('ZipArchive');
}

function ap_payroll_spreadsheet_extension(string $filePath, ?string $logicalExtension = null): string
{
    if ($logicalExtension !== null && $logicalExtension !== '') {
        return strtolower(ltrim($logicalExtension, '.'));
    }

    return strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
}

/** True when SimpleXLSX can read .xlsx (internal unzip via zlib). */
function ap_payroll_simplexlsx_runtime_ready(): bool
{
    return extension_loaded('zlib') && class_exists(\Shuchkin\SimpleXLSX::class);
}

/**
 * Whether this file can be read with our stack (PhpSpreadsheet and/or SimpleXLSX).
 */
function ap_payroll_can_read_spreadsheet(string $filePath, ?string $logicalExtension = null): bool
{
    $ext = ap_payroll_spreadsheet_extension($filePath, $logicalExtension);

    if ($ext === 'xls') {
        return true;
    }

    if (in_array($ext, ['xlsx', 'xlsm', 'ods'], true)) {
        if (extension_loaded('zip') && class_exists('ZipArchive')) {
            return true;
        }
        if ($ext === 'xlsx' && ap_payroll_simplexlsx_runtime_ready()) {
            return true;
        }

        return false;
    }

    return true;
}

function ap_payroll_spreadsheet_read_error_message(?string $ext = null): string
{
    $ext = strtolower((string)$ext);

    if ($ext === 'xlsx') {
        return 'This server cannot read .xlsx files. Enable the PHP zip extension (extension=zip), '
            . 'or ensure zlib is available for the built-in fallback reader. Contact IT if needed.';
    }

    return 'This server cannot read this spreadsheet until the PHP zip extension is enabled (ask IT). '
        . 'Only .xlsx can use a fallback without zip; .xlsm / .ods still require zip.';
}

/** @deprecated Use ap_payroll_spreadsheet_read_error_message() */
function ap_payroll_zip_missing_message(): string
{
    return ap_payroll_spreadsheet_read_error_message('xlsx');
}
