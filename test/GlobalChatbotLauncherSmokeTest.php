<?php declare(strict_types=1);

/** CLI smoke test of project composition and the shared ClientStack launcher. */

$root = dirname(__DIR__, 3);
spl_autoload_register(static function(string $class) use ($root): void {
	$parts = explode('\\', ltrim($class, '\\'), 3);
	if (($parts[0] ?? '') !== 'Base3' || !isset($parts[1], $parts[2])) return;
	$file = $root . '/modules/' . $parts[1] . '/src/' . str_replace('\\', '/', $parts[2]) . '.php';
	if (is_file($file)) require_once $file;
});
foreach (['SmokeModuleRegistry', 'SmokeLinkTargetService', 'SmokeAssetResolver', 'SmokeAuthorizationService'] as $fixture) {
	require_once __DIR__ . '/Support/' . $fixture . '.php';
}

use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\ClientStack\ClientStackPlugin;
use Base3\ClientStack\GlobalChatbotLauncher\GlobalChatbotLauncherBootstrap;
use Base3\Base3Moodle\Adapter\MoodleLanguage;
use Base3\Base3Moodle\Adapter\MoodleMvcView;
use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\Core\Translation\NoTranslation\NoTranslation;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\Base3MoodleLab\Base3MoodleLabPlugin;
use Base3\Base3MoodleLab\Output\Base3MoodleGlobalChatbotLauncherOutput;
use Base3\Base3MoodleLab\Service\MoodleChatbotConfiguration;
use Base3\Base3MoodleLab\Test\Support\SmokeModuleRegistry;
use Base3\Base3MoodleLab\Test\Support\SmokeLinkTargetService;
use Base3\Base3MoodleLab\Test\Support\SmokeAssetResolver;
use Base3\Base3MoodleLab\Test\Support\SmokeAuthorizationService;
use Base3\ClientStack\GlobalChatbotLauncher\GlobalChatbotLauncherFeature;
use Base3\Chatbot\SettingsTab\ChatbotconfigSettingsTab;

function verifyMoodleLauncher(bool $check, string $description): void {
	if (!$check) throw new RuntimeException('FAILED: ' . $description);
}
function get_config(string $component, string $key): mixed {
	throw new RuntimeException('Launcher must not read native Moodle settings: ' . $key);
}

$translation = new NoTranslation();
$link = new SmokeLinkTargetService();
$container = new ServiceLocator();
$container->set(ITranslation::class, $translation);
$container->set(ILinkTargetService::class, $link);
$modules = new SmokeModuleRegistry();
$container->set(IModuleRegistry::class, $modules);
(new Base3MoodleLabPlugin($container))->init();

$config = $container->get('chatbotConfigDisplayData');
verifyMoodleLauncher($config['group'] === MoodleChatbotConfiguration::GLOBAL_CHATBOT_GROUP
	&& $config['name'] === MoodleChatbotConfiguration::GLOBAL_CHATBOT_NAME, 'one project-owned chatbot identity');
$actions = ['list', 'stat', 'mkdir', 'delete', 'rmdir', 'copy', 'move', 'uploadStart', 'uploadChunk', 'uploadStatus', 'uploadFinish', 'uploadAbort', 'download'];
verifyMoodleLauncher(array_keys($config['resources']['endpoints']) === $actions, 'all native FileManager actions available');
foreach ($actions as $action) {
	parse_str((string)parse_url($config['resources']['endpoints'][$action], PHP_URL_QUERY), $params);
	verifyMoodleLauncher(($params['name'] ?? '') === 'base3moodlefilemanageroutput'
		&& ($params['fm_action'] ?? '') === $action, 'generic dispatch for ' . $action);
}

$authorization = new SmokeAuthorizationService(false);
$language = new MoodleLanguage();
$language->setLanguage('en');
define('DIR_PLUGIN', $root . '/modules/');
$container->set(IAuthorizationService::class, $authorization, IContainer::SHARED);
$container->set(ISettingsStore::class, static function() {
	throw new RuntimeException('Launcher must not resolve the SettingsStore.');
});
$container->set(IAssetResolver::class, new SmokeAssetResolver());
$container->set(IMvcView::class, fn() => new MoodleMvcView($language, $modules));
(new ClientStackPlugin($container))->init();
$bootstrap = $container->get(GlobalChatbotLauncherBootstrap::class);
verifyMoodleLauncher($bootstrap instanceof GlobalChatbotLauncherBootstrap, 'ClientStack owns the launcher bootstrap binding');
// Exercise the same constructor autowiring used by the Moodle output discovery.
define('DIR_TMP', sys_get_temp_dir() . '/base3-moodle-launcher-smoke-' . bin2hex(random_bytes(8)) . '/');
require_once $root . '/moodle/local/base3/classes/ModuleCatalog.php';
require_once $root . '/moodle/local/base3/classes/MoodleClassMap.php';
$map = new \local_base3\MoodleClassMap($container, new \local_base3\ModuleCatalog(DIR_PLUGIN));
$launcher = $map->instantiate(Base3MoodleGlobalChatbotLauncherOutput::class);
verifyMoodleLauncher($launcher instanceof Base3MoodleGlobalChatbotLauncherOutput, 'Moodle constructor autowiring uses the common bootstrap');
verifyMoodleLauncher($launcher->getOutput('html') === '', 'denied feature has no launcher');
$authorization->indeterminate = true;
verifyMoodleLauncher($launcher->getOutput('html') === '', 'indeterminate feature has no launcher');
$authorization->indeterminate = false;
$authorization->allowed = true;
verifyMoodleLauncher($launcher->getOutput('json') === '', 'non-HTML output has no launcher');

$labelAttributes = [
	'button-label' => 'launcher_label',
	'header-title' => 'launcher_label',
	'close-label' => 'close_chatbot',
	'loading-label' => 'loading_chatbot',
	'load-error' => 'load_error',
	'resize-label' => 'window_resizable',
	'mode-overlay-label' => 'window_mode_overlay',
	'mode-modal-label' => 'window_mode_modal',
	'mode-docked-label' => 'window_mode_docked',
	'mode-cover-label' => 'window_mode_cover',
	'mode-fullscreen-label' => 'window_mode_fullscreen',
	'mode-menu-label' => 'window_mode_menu',
	'preferences-label' => 'window_preferences',
	'preference-resizable-overlay-label' => 'resizable_overlay',
	'preference-resizable-modal-label' => 'resizable_modal',
	'preference-resizable-docked-label' => 'resizable_docked',
	'preference-remember-last-mode-label' => 'remember_last_mode',
	'preference-reopen-overlay-label' => 'reopen_overlay',
	'preference-reopen-docked-label' => 'reopen_docked'
];
$legacyFlags = ['mode-overlay-enabled', 'mode-modal-enabled', 'mode-docked-enabled',
	'mode-cover-enabled', 'mode-fullscreen-enabled', 'resizable-overlay', 'resizable-modal',
	'resizable-docked', 'remember-last-mode', 'reopen-overlay', 'reopen-docked'];
foreach (['ar', 'bg', 'de', 'en', 'es', 'fr', 'hi', 'it', 'pl', 'pt', 'ru', 'zh'] as $lang) {
	$language->setLanguage($lang);
	$html = $launcher->getOutput('html');
	verifyMoodleLauncher(str_contains($html, 'data-base3-global-chatbot-launcher')
		&& str_contains($html, 'data-dock-target="body"')
		&& str_contains($html, 'data-dock-header-target="nav.navbar.fixed-top"')
		&& str_contains($html, 'data-config-group="chatbot"')
		&& str_contains($html, 'data-config-name="default"')
		&& str_contains($html, 'data-launcher-icon=""')
		&& str_contains($html, 'globalchatbotlauncher/styles/globalchatbotlauncher.css')
		&& str_contains($html, 'globalchatbotlauncher/index.js')
		&& !str_contains($html, 'bubble.js'), 'shared launcher, identity and Moodle docking: ' . $lang);
	verifyMoodleLauncher(preg_match('/data-ajax-url="([^"]+)"/', $html, $match) === 1, 'launcher URL');
	$url = html_entity_decode($match[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
	verifyMoodleLauncher(parse_url($url, PHP_URL_PATH) === '/local/base3/ajax.php'
		&& ($params['name'] ?? '') === 'chatbotdisplay' && ($params['out'] ?? '') === 'html'
		&& ($params['sesskey'] ?? '') === 'test-session', 'existing Moodle AJAX route and session key');
	$identity = json_decode(base64_decode(strtr($params['base3_display_data'], '-_', '+/'), true), true, 512, JSON_THROW_ON_ERROR);
	verifyMoodleLauncher($identity === ['config_group' => 'chatbot', 'config_name' => 'default'], 'canonical chatbot identity in URL');
	$bricks = parse_ini_file(DIR_PLUGIN . 'ClientStack/lang/GlobalChatbotLauncher/' . $lang . '.ini', true)['globalchatbotlauncher'];
	foreach ($labelAttributes as $attribute => $key) {
		$value = $bricks[$key] ?? '';
		verifyMoodleLauncher($value !== '' && str_contains($html, 'data-' . $attribute . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'), 'canonical localized ' . $attribute . ': ' . $lang);
	}
	foreach ($legacyFlags as $flag) {
		verifyMoodleLauncher(!str_contains($html, 'data-' . $flag . '='), 'no central launcher flag: ' . $flag);
	}
}
$authorization->allowed = false;
verifyMoodleLauncher($launcher->getOutput('html') === '', 'withdrawn feature has no launcher');
$authorization->allowed = true;
$feature = new GlobalChatbotLauncherFeature($translation);
verifyMoodleLauncher($feature->getDefaultAudience() === ['group' => 'authenticated']
	&& $feature::getName() === 'globalchatbotlauncherfeature', 'one shared launcher feature');
$tab = new ChatbotconfigSettingsTab($translation, $authorization, $config);
verifyMoodleLauncher($tab->getDisplayData() === $config, 'generic ChatbotconfigSettingsTab receives Moodle project configuration');
verifyMoodleLauncher(!is_file(__DIR__ . '/../src/Feature/GlobalChatbotLauncherFeature.php')
	&& !is_file(__DIR__ . '/../src/Service/Base3MoodleLabSettings.php'), 'obsolete duplicate owners removed');

echo "Moodle shared launcher and project settings smoke test passed.\n";
