<?php
/**
 * Inline @font-face for Public Sans. Uses $appBasePath or $basePath + /assets/fonts/public-sans/
 * so font URLs always match the app base (avoids relative-CSS resolution issues on some hosts).
 */
declare(strict_types=1);
$__psRoot = rtrim((string) ($appBasePath ?? $basePath ?? ''), '/') . '/assets/fonts/public-sans/';
$__psUrl = static function (string $file) use ($__psRoot): string {
    return htmlspecialchars($__psRoot . $file, ENT_QUOTES, 'UTF-8');
};
?>
<style id="public-sans-fontfaces">
@font-face{font-family:"Public Sans";font-style:normal;font-weight:300;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-Light.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:italic;font-weight:300;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-LightItalic.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:normal;font-weight:400;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-Regular.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:italic;font-weight:400;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-Italic.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:normal;font-weight:500;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-Medium.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:italic;font-weight:500;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-MediumItalic.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:normal;font-weight:600;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-SemiBold.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:italic;font-weight:600;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-SemiBoldItalic.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:normal;font-weight:700;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-Bold.ttf'); ?>") format("truetype");}
@font-face{font-family:"Public Sans";font-style:italic;font-weight:700;font-display:swap;src:url("<?php echo $__psUrl('PublicSans-BoldItalic.ttf'); ?>") format("truetype");}
</style>
