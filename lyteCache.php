<?php
/*
 * simple proxy for YouTube images
 *
 * @param string origThumbUrl
 * @return image
 *
 * assumption 1: thumbnails are served from known domain ("ytimg.com","youtube.com","youtu.be")
 * assumption 2: thumbnails are always jpg
 *
 */

// no error reporting, those break header() output but only if standalone to avoid impact on other plugins.
if ( ! defined( 'ABSPATH' ) ) {
    error_reporting( 0 );
}

// include our custom configuration file in case it exists
$wp_root_path = dirname(__FILE__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR;
if ( file_exists( $wp_root_path . 'lyteCache-config.php' ) ) {
    require_once( $wp_root_path . 'lyteCache-config.php' );
}

/*
 * step 0: set constant for dir where thumbs are stored + declaring some variables
 */

if ( ! defined( 'LYTE_CACHE_DIR' ) ) {
    define( 'WP_CONTENT_DIR', dirname( dirname( __DIR__ ) ) );
    define( 'LYTE_CACHE_CHILD_DIR', 'cache/lyteCache' );
    define( 'LYTE_CACHE_DIR', WP_CONTENT_DIR .'/'. LYTE_CACHE_CHILD_DIR );
}

$lyte_thumb_error      = '';
$lyte_thumb_dontsave   = '';
$thumbContents         = '';
$lyte_thumb_report_err = false;

/*
 * step 1: get vid ID (or full thumbnail URL) from request and validate
 */

$origThumbURL = get_origThumbUrl();

// should we output debug info in a header?
if ( array_key_exists( 'reportErr', $_GET ) ) {
    $lyte_thumb_report_err = true;
}

/*
 * step 2: check if it is safe to serve from cache and redirect if not.
 */
if ( ! file_exists( LYTE_CACHE_DIR ) || file_exists( LYTE_CACHE_DIR . '/localThumbsDisabled.txt' ) || ( file_exists( LYTE_CACHE_DIR . '/doubleCheckLyteThumbnailCache.txt' ) && ! array_key_exists( 'lyteCookie', $_COOKIE ) ) ) {
    // local thumbnail caching not on or no cookie found, redirect to original at youtube.
    $lyte_thumb_error = 'possible hotlinker/';
    lyte_thumb_fallback();
}

/*
 * step 3: check for directory wp-content/cache/lyteCache
 */

if ( lyte_check_cache_dir( LYTE_CACHE_DIR ) === false ) {
    $lyte_thumb_dontsave = true;
    $lyte_thumb_error   .= 'checkcache fail/ ';
}

/*
 * step 4: if not in cache: fetch from YT and store in cache
 */

if ( strpos( $origThumbURL, 'http' ) !== 0 && strpos( $origThumbURL, '//' ) === 0 ) {
    $origThumbURL = 'https:' . $origThumbURL;
}

// fork: how long a cached thumbnail is used before it is fetched again, default 7 days (was 3).
if ( ! defined( 'LYTE_CACHE_THUMB_LIFETIME' ) ) {
    define( 'LYTE_CACHE_THUMB_LIFETIME', 7 * 24 * 60 * 60 );
}

$localThumb  = LYTE_CACHE_DIR . '/' . md5( $origThumbURL ) . '.jpg';
$now         = time();
$thumbCached = is_file( $localThumb );
$thumbFresh  = ( $thumbCached && filemtime( $localThumb ) + LYTE_CACHE_THUMB_LIFETIME >= $now );

// fork: a fresh cached thumbnail the client already has needs no file read at all.
if ( $thumbFresh && ! $lyte_thumb_dontsave && lyte_thumb_not_modified( filemtime( $localThumb ) ) ) {
    header( 'HTTP/1.1 304 Not Modified' );
    exit;
}

if ( ! $thumbFresh || $lyte_thumb_dontsave ) {
    $thumbContents = lyte_get_thumb( $origThumbURL );

    if ( $thumbContents == '' && $thumbCached && ! $lyte_thumb_dontsave ) {
        // fork: refetch failed but there is an old copy; keep serving it and only retry in an hour
        // instead of making every visitor wait for the YouTube timeout.
        @touch( $localThumb, $now - LYTE_CACHE_THUMB_LIFETIME + 3600 );
        clearstatcache( true, $localThumb );
    }

    if ( $thumbContents != '' && ! $lyte_thumb_dontsave ) {
        // save file but immediately check if it is a jpeg and delete if not.
        file_put_contents( $localThumb, $thumbContents );
        if ( ! is_jpeg( $localThumb ) ) {
            unlink( $localThumb );
            $thumbContents     = '';
            $lyte_thumb_error .= 'deleted as not jpeg/ ';
        }
    }
}

/*
 * step 5: serve img
 */

if ( $thumbContents == '' && ! $lyte_thumb_dontsave && file_exists( $localThumb ) && is_jpeg( $localThumb ) ) {
    $thumbContents = file_get_contents( $localThumb );
} else {
    $lyte_thumb_error .= 'not from cache/ ';
}

if ( $thumbContents != '' && 0 === strpos( $thumbContents, "\xFF\xD8\xFF" ) ) {
    lyte_output_image( $thumbContents );
} else {
    $lyte_thumb_error .= 'no thumbContent/ ';
    lyte_thumb_fallback();
}

function lyte_output_image( $thumbContents, $contentType = 'image/jpeg' ) {
    global $lyte_thumb_error, $lyte_thumb_report_err, $localThumb;

    if ( $lyte_thumb_error !== '' && $lyte_thumb_report_err ) {
        header('X-lyte-error:  '.$lyte_thumb_error);
    }

    // fork: $localThumb was not in scope here, so Last-Modified was always 1970 and a 304 never happened.
    $modTime = ( 'image/jpeg' === $contentType && ! empty( $localThumb ) && is_file( $localThumb ) ) ? filemtime( $localThumb ) : time();

    date_default_timezone_set( 'UTC' );
    $modTimeMatch = ( 'image/jpeg' === $contentType && lyte_thumb_not_modified( $modTime ) );

    if ( $modTimeMatch ) {
        header( 'HTTP/1.1 304 Not Modified' );
        header( 'Connection: close' );
    } else {
        // send all sorts of headers
        if ( ! defined( 'LYTE_CACHE_EXPIRE_TIME' ) ) {
            $expireTime = 60 * 60 * 24 * 7; // 1w
        } else {
            $expireTime = LYTE_CACHE_EXPIRE_TIME;
        }
        header( 'Content-Length: '. strlen( $thumbContents) );
        header( 'Cache-Control: max-age=' . $expireTime . ', public, immutable' );
        header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $expireTime ).' GMT' );
        header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modTime ) . ' GMT' );
        header( 'Content-Type: ' . $contentType );
        header( 'X-Content-Type-Options: nosniff' );
        echo $thumbContents;
    }
    exit;
}

/*
 * helper functions
 */
function lyte_thumb_not_modified( $modTime ) {
    return ( isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) && $modTime && strtotime( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) === $modTime );
}

function is_jpeg( $in ) {
    // reliable checks based on exif/ mime type.
    if ( function_exists( 'exif_imagetype' ) && exif_imagetype( $in ) === IMAGETYPE_JPEG ) {
        return true;
    } else if ( function_exists( 'mime_content_type' ) && mime_content_type( $in ) === 'image/jpeg' ) {
        return true;
    }

    // only rely on file extension if exif/mime functions are not available.
    if ( ! function_exists( 'exif_imagetype' ) && ! function_exists( 'mime_content_type' ) && ( strpos( $in, '.jpg' ) === strlen( $in ) -4 ) ) {
        return true;
    } else {
        return false;
    }
}

function lyte_check_cache_dir( $dir ) {
    if ( ! file_exists( $dir ) || ! is_writable( $dir ) ) {
        return false;
    }

    return true;
}

function lyte_get_thumb( $thumbUrl ) {
    global $lyte_thumb_error;
    if ( function_exists( 'curl_init' ) ) {
        $curl = curl_init();
        curl_setopt( $curl, CURLOPT_URL, $thumbUrl );
        curl_setopt( $curl, CURLOPT_USERAGENT, 'Mozilla/4.0 (compatible; MSIE 7.0; Windows NT 5.2; .NET CLR 1.1.4322; .NET CLR 2.0.50727)');
        curl_setopt( $curl, CURLOPT_RETURNTRANSFER, 1 );
        curl_setopt( $curl, CURLOPT_CONNECTTIMEOUT, 5 );
        curl_setopt( $curl, CURLOPT_TIMEOUT, 10 );
        // fork: https only, never follow redirects, thumbnails are small.
        if ( defined( 'CURLOPT_PROTOCOLS' ) && defined( 'CURLPROTO_HTTPS' ) ) {
            curl_setopt( $curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS );
        }
        curl_setopt( $curl, CURLOPT_FOLLOWLOCATION, false );
        curl_setopt( $curl, CURLOPT_MAXFILESIZE, 5 * 1024 * 1024 );
        $str = curl_exec( $curl );
        $err = curl_error( $curl );

        // fallback to hqdefault.jpg if maxresdefault.jpg is missing
        $info = curl_getinfo($curl);
        if ( 404 === $info['http_code'] && false !== strpos( $thumbUrl, 'maxresdefault.jpg' ) ) {
            curl_setopt( $curl, CURLOPT_URL, str_replace( 'maxresdefault.jpg', 'hqdefault.jpg', $thumbUrl ) );
            $str = curl_exec( $curl );
            $err = curl_error( $curl );
        }

        curl_close( $curl );
        if ( ! $err && $str != '' ) {
            return $str;
        } else {
            $lyte_thumb_error .= 'curl err: ' . $err . '/ ';
        }
    } else {
        $lyte_thumb_error .= 'no curl/ ';
    }


    // if no curl or if curl error, fall back to file_get_contents()
    // using a stream context so the fallback also has a bounded timeout.
    $ctx = stream_context_create( array( 'http' => array( 'timeout' => 10, 'follow_location' => 0, 'max_redirects' => 0 ) ) );
    return file_get_contents( $thumbUrl, false, $ctx );
}

function get_origThumbURL() {
    $invalid      = false;
    $origThumbURL = '';

    // fork: only a plain string is acceptable (origThumbUrl[]=... is not).
    if ( ! array_key_exists( 'origThumbUrl', $_GET ) || ! is_string( $_GET['origThumbUrl'] ) ) {
        $_GET['origThumbUrl'] = '';
    }

    // if origThumbUrl has no scheme prepend it with "https:" (else filter_var fails).
    if ( 0 === strpos( $_GET['origThumbUrl'], '//' ) ) {
        $_GET['origThumbUrl'] = 'https:' . $_GET['origThumbUrl'];
    }

    // get thumbnail-url from request.
    if ( array_key_exists( 'origThumbUrl', $_GET ) && $_GET['origThumbUrl'] !== '' && 0 === strpos( $_GET['origThumbUrl'], 'https://' ) && false !== filter_var( $_GET['origThumbUrl'], FILTER_VALIDATE_URL, FILTER_FLAG_PATH_REQUIRED ) ) {
        $origThumbURL = $_GET['origThumbUrl'];
    } else {
        $invalid = true;
    }

    // break URL in parts to investigate.
    $origThumbURL_parts = parse_url( $origThumbURL );

    // fork: no userinfo, port, backslash, whitespace or control chars; those are where URL parsers
    // (PHP's vs. curl's) can disagree about which host is meant.
    if ( ! $invalid && ( ! is_array( $origThumbURL_parts ) || empty( $origThumbURL_parts['host'] ) || empty( $origThumbURL_parts['path'] ) || isset( $origThumbURL_parts['user'] ) || isset( $origThumbURL_parts['pass'] ) || isset( $origThumbURL_parts['port'] ) || preg_match( '/[\\\\\s\x00-\x1f\x7f]/', $origThumbURL ) ) ) {
        $invalid = true;
    }
    if ( $invalid ) {
        $origThumbURL_parts = array( 'host' => '', 'path' => '' );
    }

    // make sure the thumbnail-domain is for youtube.
    // (upstream 1.8.0 added its own backslash/credentials check here; the fork's check above already covers it.)
    $origThumbDomain = strtolower( $origThumbURL_parts['host'] );
    if ( ! $invalid ) {
        $_needle_ok = false;
        foreach( array( 'ytimg.com','youtube.com','youtu.be' ) as $_needle ) {
            // the orginal thumb URL has to be from one of the
            // youtube domains with either an exact match or with a
            // substring-end-match with at least .domain.suffix
            if ( $_needle === $origThumbDomain || str_ends_in( $origThumbDomain, '.'.$_needle ) ) {
                $_needle_ok = true;
                break;
            }
        }
        if ( ! $_needle_ok ) {
            $invalid = true;
        }
    }

    // and make sure the thumbnail-url is for an image (.jpg)
    $origThumbPath = $origThumbURL_parts['path'];
    if ( ! $invalid && strpos( $origThumbPath, '.jpg' ) !== strlen( $origThumbPath ) - 4 ) {
        $invalid = true;
    }

    // fork: only real thumbnail paths (/vi/<id>/<name>.jpg) and never a query string or fragment,
    // so one image can not be requested (and stored) under endless different URLs.
    if ( ! $invalid && ! preg_match( '#^/vi/[A-Za-z0-9_-]{1,64}/[A-Za-z0-9_-]{1,40}\.jpg$#', $origThumbPath ) ) {
        $invalid = true;
    }
    if ( ! $invalid ) {
        $origThumbURL = 'https://' . $origThumbDomain . $origThumbPath;
    }

    // one of the above checks was not OK, so replace with fallback thumb URL (grey background).
    if ( $invalid ) {
        $origThumbURL = 'https://i.ytimg.com/vi/thisisnotavalidvid/hqdefault.jpg';
    }

    return $origThumbURL;
}

function lyte_thumb_fallback() {
    global $origThumbURL, $lyte_thumb_error, $lyte_thumb_report_err;
    // if for any reason we can't show a local thumbnail, we redirect to the original one

    if ( file_exists( LYTE_CACHE_DIR . '/disableThumbFallback.txt' ) ) {
        // This is a 10x10 Pixel GIF with grey background
        $thumb_error =  base64_decode('R0lGODdhCgAKAIABAMzMzP///ywAAAAACgAKAAACCISPqcvtD2MrADs=');
        lyte_output_image( $thumb_error, 'image/gif' );
    }

    if ( strpos( $origThumbURL, 'http' ) !== 0) {
            $origThumbURL = 'https:' . $origThumbURL;
    }
    if ( $lyte_thumb_report_err ) {
        header( 'X-lyte-error:  '.$lyte_thumb_error );
    }
    // avoid caching and use a "soft" redirect, as we might have got here due to some temporary issue
    header('Cache-Control: no-cache');
    header('HTTP/1.1 302 Moved Temporarily');
    header('Location:  '.  $origThumbURL );
    exit;
}

function str_ends_in( $haystack, $needle ) {
    $length = strlen( $needle );
    return ( substr( $haystack, -$length, $length ) === $needle );
}
