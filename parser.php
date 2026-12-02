<?php

error_reporting(E_ALL);
ini_set( 'display_errors', false );
ini_set( 'log_errors', true );
ini_set( 'error_log', './php-error.log' );

define( 'CSV_SEPARATOR', ',' );
define( 'CSV_ENCLOSURE', '"' );
define( 'CSV_ESCAPE', '"' );

define( 'JSON_FILE', './build/acf-options.json' );
define( 'CSV_FILE', './alerts-log.csv' );

/**
 * Escape strings for display
 *
 * @link https://stackoverflow.com/questions/3426090/how-do-you-make-strings-xml-safe
 * @param string $string The string to escape
 * @return string
 */
function escape( $string ) {
    return htmlspecialchars( $string, ENT_XML1 );
}

/**
 * return a line for the CSV
 * 
 * @param array $args potential items for the CSV line
 * @return array
 */
function return_csv_line( $args = [] ) {
    $args = array_merge( 
        $args,
        [
            'header'      => 'header',
            'description' => 'description',
            'link_title'  => 'link_title',
            'link_url'    => 'link_url',
            'link_target' => 'link_target',
            'time'        => 'time',
        ]
    );

    return [
        $args['header'],
        $args['description'],
        $args['link_title'],
        $args['link_url'],
        $args['link_target'],
        $args['time'],
    ];
}

/**
 * Extract alerts from the current Gatsby payload or the legacy flat payload.
 *
 * @param string $json The scraped JSON payload.
 * @return array|false The alert list, or false when the JSON shape is invalid.
 */
function extract_alerts( $json ) {
    $payload = json_decode( $json, true );

    if ( ! is_array( $payload ) ) {
        error_log( 'Could not decode scraped JSON: ' . json_last_error_msg() );
        return false;
    }

    $alerts = $payload['data']['wp']['themeGeneralSettings']['acfHeaderAlerts']['alerts'] ?? null;

    if ( is_array( $alerts ) ) {
        return $alerts;
    }

    // Continue accepting the flat alert array produced by the old ACF endpoint.
    if ( array_is_list( $payload ) ) {
        return $payload;
    }

    error_log( 'Scraped JSON did not contain a header alert list' );
    return false;
}

/**
 * Loop through the JSON file, and:
 * - check to see if the items in the JSON file are already in the JSON file
 * - if the line isn't in the JSON file, echo it in the CSV format we expect
 *
 * @param resource $json_handle The scraped options JSON
 * @param resource $csv_handle  The CSV of past PDFs
 */
function iterate( $json_handle, $csv_handle ) {
    $json = stream_get_contents( $json_handle );
    $alerts = extract_alerts( $json );

    $csv_contents = file_get_contents( CSV_FILE );

    error_log( var_export( $csv_contents, true ));

    if ( false === $alerts ) {
        exit(3);
    }

    foreach ( $alerts as $alert ) {
        error_log( var_export( $alert, true ) );

        $new_entry = [];
        $new_entry['header']      = $alert['header'] ?? '';
        $new_entry['description'] = $alert['description'] ?? '';
        $new_entry['link_title']  = $alert['link']['title'] ?? '';
        $new_entry['link_url']    = $alert['link']['url'] ?? '';
        $new_entry['link_target'] = $alert['link']['target'] ?? '';
        $new_entry['time']        = time();

        if ( str_starts_with( $new_entry['link_url'], '/' ) ) {
            $new_entry['link_url'] = 'https://cota.com' . $new_entry['link_url'];
        }

        error_log( var_export( $new_entry, true ) );

        $check_value = generate_csv_line_for_checking( $new_entry );

        // check if the link_url exists in the file already
        if ( ! str_contains( $csv_contents, $check_value ) ) {
            // if not, then write it to the file
            fputcsv(
                $csv_handle,
                $new_entry
            );
            rewind( $csv_handle );
        } else {
            error_log( "\n" );
            error_log( "Item not added to CSV because it already exists:" );
            error_log( var_export( $check_value, true ) );
        }
    }
};

/**
 * Generate a line for the CSV, for checking pre-existence
 *
 * @link https://www.php.net/manual/en/function.fputcsv.php#74118
 * @return string The CSV line for checking pre-existence
 */
function generate_csv_line_for_checking( $entry ) {
    $csv = fopen('php://temp/maxmemory:'. (5*1024*1024), 'r+');

    // this changes from one run to the next; we don't need to incorporate it in the check
    unset( $entry['time'] );
    fputcsv( $csv, $entry );
    rewind( $csv );
    $output = trim( stream_get_contents( $csv ) );

    return $output;
}

/**
 * Parse the JSON to populate the CSV.
 * 
 * @return void
 */
function main() {
    /**
     * Read from the scraped files
     */
    $json_handle = fopen( JSON_FILE, 'r' );
    $csv_handle  = fopen( CSV_FILE, 'a+' );

    if ( false === $json_handle ) {
        error_log( 'error accessing scraped JSON' );
        exit(1);
    }

    if ( false === $csv_handle ) {
        error_log( 'error creating or accessing csv file' );
        exit(2);
    }

    rewind( $csv_handle );
    rewind( $json_handle );

    iterate( $json_handle, $csv_handle );
    fclose( $csv_handle );
}

main();