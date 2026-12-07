<?php
namespace YayLoyalty\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans merchant CSS so it can't load anything from another site or close its style tag. Drops every
 * `@import` and every declaration with a url() outside the store; keeps the rest byte for byte. Matches
 * on a copy with comments removed and escapes decoded, and cuts from the original.
 */
final class CssSanitizer {

    private const ESCAPED_DELIMITERS = [
        '"' => '%22',
        "'" => '%27',
        '(' => '%28',
        ')' => '%29',
    ];

    public static function clean( string $css ): string {
        $css        = str_replace( "\0", '', mb_scrub( $css, 'UTF-8' ) );
        $out        = '';
        $skip_depth = 0;

        foreach ( self::chunks( $css ) as list( $text, $delimiter ) ) {
            if ( $skip_depth > 0 ) {
                if ( '{' === $delimiter ) {
                    ++$skip_depth;
                } elseif ( '}' === $delimiter ) {
                    --$skip_depth;
                }
                continue;
            }

            $plain = self::normalize( $text );

            if ( 0 === strpos( ltrim( $plain ), '@import' ) ) {
                if ( '{' === $delimiter ) {
                    $skip_depth = 1;
                } elseif ( '}' === $delimiter ) {
                    $out .= '}';
                }
                continue;
            }

            if ( self::loads_outside( $plain ) ) {
                $out .= ';' === $delimiter ? '' : $delimiter;
                continue;
            }

            $out .= $text . $delimiter;
        }

        do {
            $before = $out;
            $out    = preg_replace( '#</style#i', '', $out );
        } while ( $before !== $out );

        return trim( $out );
    }

    /**
     * Splits $css into statements: each is its text and the `;`, `{` or `}` that ends it (empty at the end),
     * ignoring delimiters inside strings, comments, escapes, parentheses and brackets.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private static function chunks( string $css ): array {
        $chunks = [];
        $buffer = '';
        $depth  = 0;
        $quote  = '';
        $length = strlen( $css );

        for ( $i = 0; $i < $length; $i++ ) {
            $char = $css[ $i ];

            if ( '\\' === $char && $i + 1 < $length ) {
                $buffer .= $char . $css[ ++$i ];
                continue;
            }
            if ( '' !== $quote ) {
                $buffer .= $char;
                if ( $char === $quote || "\n" === $char ) {
                    $quote = '';
                }
                continue;
            }
            if ( '/' === $char && '*' === ( $css[ $i + 1 ] ?? '' ) ) {
                $end     = strpos( $css, '*/', $i + 2 );
                $end     = false === $end ? $length : $end + 2;
                $buffer .= substr( $css, $i, $end - $i );
                $i       = $end - 1;
                continue;
            }
            if ( '"' === $char || "'" === $char ) {
                $quote = $char;
            } elseif ( '(' === $char || '[' === $char ) {
                ++$depth;
            } elseif ( ( ')' === $char || ']' === $char ) && $depth > 0 ) {
                --$depth;
            } elseif ( 0 === $depth && ( ';' === $char || '{' === $char || '}' === $char ) ) {
                $chunks[] = [ $buffer, $char ];
                $buffer   = '';
                continue;
            }
            $buffer .= $char;
        }

        if ( '' !== $buffer ) {
            $chunks[] = [ $buffer, '' ];
        }

        return $chunks;
    }

    /** $text as the browser reads it: comments outside strings removed, escapes decoded, lowercased. */
    private static function normalize( string $text ): string {
        $plain  = '';
        $quote  = '';
        $length = strlen( $text );

        for ( $i = 0; $i < $length; $i++ ) {
            $char = $text[ $i ];

            if ( '\\' === $char && $i + 1 < $length ) {
                $plain .= $char . $text[ ++$i ];
                continue;
            }
            if ( '' !== $quote ) {
                $plain .= $char;
                if ( $char === $quote || "\n" === $char ) {
                    $quote = '';
                }
                continue;
            }
            if ( '/' === $char && '*' === ( $text[ $i + 1 ] ?? '' ) ) {
                $end = strpos( $text, '*/', $i + 2 );
                $i   = false === $end ? $length : $end + 1;
                continue;
            }
            if ( '"' === $char || "'" === $char ) {
                $quote = $char;
            }
            $plain .= $char;
        }

        $decoded = preg_replace_callback(
            '/\\\\(?:([0-9a-fA-F]{1,6})[ \t\n\r\f]?|(\r\n|[\n\r\f])|(.))/su',
            static function ( array $found ): string {
                if ( isset( $found[3] ) && '' !== $found[3] ) {
                    $char = $found[3];
                } elseif ( isset( $found[2] ) && '' !== $found[2] ) {
                    return '';
                } else {
                    $code = hexdec( $found[1] );
                    $char = ( 0 === $code || $code > 0x10FFFF || ( $code >= 0xD800 && $code <= 0xDFFF ) ) ? "\u{FFFD}" : mb_chr( $code, 'UTF-8' );
                }

                // An escaped quote or parenthesis stays inside the URL, so it must not end a match here.
                return strtr( $char, self::ESCAPED_DELIMITERS );
            },
            $plain
        );

        return strtolower( (string) $decoded );
    }

    /** Whether a normalized statement references a file outside the store, in url(), src(), or a string in image(), image-set() or cross-fade(). */
    private static function loads_outside( string $plain ): bool {
        $refs = [];

        if ( preg_match_all( '/(?:url|src)\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)]*))/s', $plain, $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) {
                $refs[] = $match[1] . ( $match[2] ?? '' ) . ( $match[3] ?? '' );
            }
        }
        if ( preg_match( '/(?:image|image-set|cross-fade)\(/', $plain ) && preg_match_all( '/"([^"]*)"|\'([^\']*)\'/s', $plain, $strings, PREG_SET_ORDER ) ) {
            foreach ( $strings as $string ) {
                $refs[] = $string[1] . ( $string[2] ?? '' );
            }
        }

        foreach ( $refs as $ref ) {
            if ( ! self::is_own_file( $ref ) ) {
                return true;
            }
        }

        return false;
    }

    /** Whether the browser would fetch $ref from this store: data:, a fragment, a relative path, or this host. */
    private static function is_own_file( string $ref ): bool {
        $ref = str_replace( '\\', '/', trim( str_replace( [ "\t", "\n", "\r" ], '', $ref ), "\x00..\x20" ) );

        if ( '' === $ref || '#' === $ref[0] ) {
            return true;
        }
        if ( false !== strpos( $ref, '@' ) ) {
            return false;
        }
        if ( preg_match( '/^([a-z][a-z0-9+.\-]*):(.*)$/s', $ref, $scheme ) ) {
            if ( 'data' === $scheme[1] ) {
                return true;
            }

            return in_array( $scheme[1], [ 'http', 'https' ], true ) && self::is_own_host( $scheme[2] );
        }

        return 0 === strpos( $ref, '//' ) ? self::is_own_host( $ref ) : true;
    }

    /** $rest is a URL after its scheme; any number of leading slashes still means an authority follows. */
    private static function is_own_host( string $rest ): bool {
        $authority = preg_split( '#[/?\#]#', ltrim( $rest, '/' ), 2 )[0];
        $at        = strrpos( $authority, '@' );
        $authority = false === $at ? $authority : substr( $authority, $at + 1 );
        $host      = rtrim( (string) preg_replace( '/:\d*$/', '', $authority ), '.' );

        return '' !== $host && in_array( $host, self::own_hosts(), true );
    }

    /** @return string[] */
    private static function own_hosts(): array {
        $hosts = [];

        foreach ( [ home_url(), site_url() ] as $url ) {
            $host = wp_parse_url( $url, PHP_URL_HOST );
            if ( is_string( $host ) && '' !== $host ) {
                $hosts[] = strtolower( $host );
            }
        }

        return $hosts;
    }
}
