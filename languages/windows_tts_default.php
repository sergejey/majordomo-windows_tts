<?php

$dictionary = array(
	'WINDOWS_TTS_LOG_PROCESSING' => 'Processing %s: %s',
);

foreach ($dictionary as $key => $value) {
	if (!defined('LANG_' . $key)) {
		define('LANG_' . $key, $value);
	}
}
