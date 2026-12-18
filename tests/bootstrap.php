<?php
/**
 * PHPUnit bootstrap file.
 *
 * This repo is not a plugin: the modular sources under src/Prc/ and the loose
 * snippet files under snippets/ are the code under test, so they are required
 * directly at muplugins_loaded instead of a plugin main file. The legacy
 * form plugin is intentionally NOT loaded: phase 1 leaves the applications
 * already submitted where they are (ADR-0024) and the tests only cover what
 * this repository registers.
 *
 * @package Prc
 */

// Keep application fixtures available to every test case.
require_once dirname( __DIR__ ) . '/vendor/ateeducacion/wp-snippet-app-kit/config/bootstrap.php';
require_once __DIR__ . '/PrcFixtures.php';
