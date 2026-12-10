<?php
/**
 * Groupcade emails: a small branded HTML email (Sticker Book look) with a plain-text part.
 * Tables and inline styles only, so Gmail, Outlook and iPhone Mail all show it the same.
 */
defined( 'ABSPATH' ) || exit;

class GC_Mail {

	/** @var string Plain-text part for the next send. */
	private static $alt = '';

	/**
	 * Send an email with an HTML body and a plain-text alternative.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $html    Full HTML document (see wrap()).
	 * @param string $text    Plain-text version.
	 * @param string $from    "Name <address>".
	 */
	public static function send( $to, $subject, $html, $text, $from ) {
		self::$alt = $text;
		add_action( 'phpmailer_init', array( __CLASS__, 'alt_body' ) );
		$ok = wp_mail( $to, $subject, $html, array( 'From: ' . $from, 'Content-Type: text/html; charset=UTF-8' ) );
		remove_action( 'phpmailer_init', array( __CLASS__, 'alt_body' ) );
		self::$alt = '';
		return $ok;
	}

	/** @param PHPMailer\PHPMailer\PHPMailer $m */
	public static function alt_body( $m ) {
		if ( '' !== self::$alt ) {
			$m->AltBody = self::$alt; // phpcs:ignore -- PHPMailer property.
		}
	}

	/** The sign-in code email: [subject, html, text]. */
	public static function code_email( $code, $minutes ) {
		$home    = home_url( '/' );
		$subject = $code . ' is your Groupcade code';
		$text    = "Your Groupcade sign-in code is:\n\n    $code\n\nIt works for $minutes minutes. If you didn't ask for it, you can ignore this email.\n\nGroupcade\nParty games for the whole group\n" . $home;

		$ink   = '#1B1F3B';
		$font  = "'Nunito',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
		$disp  = "'Baloo 2','Nunito',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
		$digit = esc_html( implode( ' ', str_split( $code, 3 ) ) );

		$body = '<tr><td style="padding:8px 32px 0;font-family:' . $disp . ';font-size:28px;line-height:34px;font-weight:800;color:' . $ink . ';text-align:center">Here&#8217;s your code</td></tr>'
			. '<tr><td style="padding:8px 32px 22px;font-family:' . $font . ';font-size:17px;line-height:25px;color:#3A4366;text-align:center">Type it in to sign in to Groupcade.</td></tr>'
			. '<tr><td align="center" style="padding:0 24px">'
			. '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td style="background:#FFC93C;border:3px solid ' . $ink . ';border-radius:18px;padding:16px 30px;font-family:' . $disp . ';font-size:44px;line-height:52px;font-weight:800;letter-spacing:6px;color:' . $ink . ';text-align:center;mso-line-height-rule:exactly">' . $digit . '</td></tr></table>'
			. '</td></tr>'
			. '<tr><td style="padding:22px 32px 30px;font-family:' . $font . ';font-size:15px;line-height:22px;color:#3A4366;text-align:center">It works for ' . (int) $minutes . ' minutes. If you didn&#8217;t ask for it, you can ignore this email.</td></tr>';

		return array( $subject, self::wrap( $subject, $code . ' is your Groupcade sign-in code.', $body ), $text );
	}

	/** Wrap rows of body content in the branded frame. */
	public static function wrap( $title, $preheader, $rows ) {
		$ink  = '#1B1F3B';
		$font = "'Nunito',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
		$home = home_url( '/' );
		$logo = plugins_url( 'assets/brand/email-logo-560.png', GC_FILE );
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( $home, PHP_URL_HOST ) );

		return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#CFEBFF;-webkit-text-size-adjust:100%">'
			. '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . esc_html( $preheader ) . '</div>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#CFEBFF"><tr><td align="center" style="padding:28px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:480px">'
			. '<tr><td align="center" style="padding:0 0 18px"><a href="' . esc_url( $home ) . '"><img src="' . esc_url( $logo ) . '" width="230" height="62" alt="Groupcade" style="display:block;border:0;width:230px;height:auto"></a></td></tr>'
			. '<tr><td style="background:#FFFDF7;border:3px solid ' . $ink . ';border-radius:24px;box-shadow:6px 6px 0 ' . $ink . '">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="height:18px;line-height:18px;font-size:0">&nbsp;</td></tr>' . $rows . '</table>'
			. '</td></tr>'
			. '<tr><td style="padding:22px 12px 0;font-family:' . $font . ';font-size:13px;line-height:19px;color:#3A4366;text-align:center">Party games for the whole group<br><a href="' . esc_url( $home ) . '" style="color:#4A3AFF;font-weight:700;text-decoration:none">' . esc_html( $host ) . '</a></td></tr>'
			. '</table></td></tr></table></body></html>';
	}
}
