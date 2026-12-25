<?php
/**
 * Charades, game four: act out your secret prompt, everyone else types guesses. Page: /charades/ (and /charades/CODE).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-gc-charades-prompts.php';
require_once __DIR__ . '/class-gc-charades.php';

GC_Games::register( new GC_Charades() );
GC_Charades_Prompts::init();
