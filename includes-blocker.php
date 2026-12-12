<?php
/** Rewrites the finished page so that nothing from a gated service loads before consent. */
final class CCG_Blocker {
	const HOSTS = array(
		'YouTube'          => '~(?://|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be)/~i',
		'Vimeo'            => '~(?://|\.)vimeo\.com/~i',
		'Facebook'         => '~(?://|\.)(facebook\.com|facebook\.net)/~i',
		'Donorbox'         => '~(?://|\.)donorbox\.org/~i',
		'Microsoft Clarity' => '~(?://|\.)clarity\.ms/~i',
		'X (Twitter)'      => '~(?://|\.)platform\.(twitter|x)\.com/|(?://|\.)syndication\.twitter\.com/~i',
		'Google Analytics' => '~(?://|\.)(google-analytics\.com/|googletagmanager\.com/(gtag/|gtm\.js|ns\.html))~i',
	);
	const INLINE = '~clarity\.ms/tag|platform\.(twitter|x)\.com/widgets|\bfbq\s*\(|connect\.facebook\.net|\bgtag\s*\(\s*[\'"]config|googletagmanager\.com/gt|google-analytics\.com/(analytics|ga)\.js~i';
	const ATTRS  = '((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)';

	public static function filter( $html ) {
		$re  = '~<!--.*?-->|<script\b' . self::ATTRS . '>(.*?)</script>|<iframe\b' . self::ATTRS . '>|<noscript\b[^>]*>(.*?)</noscript>~is';
		$out = preg_replace_callback( $re, array( __CLASS__, 'tag' ), $html );
		return null === $out ? $html : $out;
	}

	private static function service( $url ) {
		foreach ( self::HOSTS as $name => $re ) {
			if ( preg_match( $re, $url ) ) {
				return $name;
			}
		}
		return '';
	}

	private static function attr( $attrs, $name ) {
		return preg_match( '~(?<![\w-])' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $attrs, $m ) ? implode( '', array_slice( $m, 1 ) ) : '';
	}

	private static function tag( $m ) {
		$whole = $m[0];
		if ( 0 === strpos( $whole, '<!--' ) ) {
			return $whole;
		}
		if ( 0 === stripos( $whole, '<noscript' ) ) {
			return preg_match( '~facebook\.com/tr|googletagmanager\.com/ns~i', $whole ) ? '' : $whole;
		}
		if ( 0 === stripos( $whole, '<iframe' ) ) {
			$a    = $m[3];
			$name = self::service( self::attr( $a, 'src' ) . ' ' . self::attr( $a, 'data-src' ) );
			if ( ! $name ) {
				return $whole;
			}
			$a = preg_replace( '~(?<![\w-])(?:data-)?src(\s*=)~i', 'data-ccg-src$1', $a );
			return '<iframe data-ccg="' . $name . '"' . $a . '>';
		}
		$a    = $m[1];
		$body = $m[2];
		$type = strtolower( self::attr( $a, 'type' ) );
		if ( self::attr( $a, 'id' ) === 'ccg-js-before' || ( $type && ! preg_match( '~javascript|module~', $type ) ) ) {
			return $whole;
		}
		$src  = self::attr( $a, 'src' );
		// Inline code that already asks for consent through prcGate() is left to run.
		$name = $src ? self::service( $src ) : ( preg_match( self::INLINE, $body ) && false === strpos( $body, 'prcGate(' ) ? 'tracking' : '' );
		if ( ! $name ) {
			return $whole;
		}
		$a = preg_replace( '~(?<![\w-])type\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $a );
		$a = preg_replace( '~(?<![\w-])src(\s*=)~i', 'data-ccg-src$1', $a );
		return '<script type="text/plain" data-ccg="' . $name . '"' . ( $type ? ' data-ccg-type="' . $type . '"' : '' ) . $a . '>' . $body . '</script>';
	}
}
