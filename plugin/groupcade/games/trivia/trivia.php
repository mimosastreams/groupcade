<?php
/**
 * Trivia, game one. Page: /trivia/ (and /trivia/CODE).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-gc-trivia-bank.php';
require_once __DIR__ . '/class-gc-trivia-questions.php';
require_once __DIR__ . '/class-gc-trivia-ratings.php';
require_once __DIR__ . '/class-gc-trivia.php';

GC_Games::register( new GC_Trivia() );
GC_Trivia_Questions::init();
GC_Trivia_Ratings::init();
