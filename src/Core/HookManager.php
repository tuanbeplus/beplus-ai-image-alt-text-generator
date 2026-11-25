<?php
/**
 * HookManager — centralized registry of action and filter hook names.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Core
 */

namespace BeplusAiImageAltTextGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HookManager {

	// Service & Extension Hooks.
	public const SERVICES  = 'beplus_alt_text.services';
	public const PROVIDERS = 'beplus_alt_text.providers';

	// Filters.
	public const CONTEXT           = 'beplus_alt_text.context';
	public const PROMPT            = 'beplus_alt_text.prompt';
	public const SYSTEM_PROMPT     = 'beplus_alt_text.system_prompt';
	public const GENERATED_ALT     = 'beplus_alt_text.generated_alt';
	public const PROHIBITED_WORDS  = 'beplus_alt_text.prohibited_words';
	public const ATTACHMENT_DATA   = 'beplus_alt_text.attachment_data';
	public const LOAD_ADMIN_ASSETS = 'beplus_alt_text.load_admin_assets';
	public const MODEL_CATALOG     = 'beplus_alt_text.model_catalog';

	// Actions.
	public const BEFORE_BATCH    = 'beplus_alt_text.before_batch';
	public const AFTER_BATCH     = 'beplus_alt_text.after_batch';
	public const BEFORE_GENERATE = 'beplus_alt_text.before_generate';
	public const AFTER_GENERATE  = 'beplus_alt_text.after_generate';
	public const ALT_UPDATED     = 'beplus_alt_text.alt_updated';
	public const BACKUP_CREATED  = 'beplus_alt_text.backup_created';
	public const BACKUP_RESTORED = 'beplus_alt_text.backup_restored';

	/**
	 * Private constructor to prevent instantiation.
	 */
	private function __construct() {}
}
