<?php declare(strict_types=1);

namespace Base3\Base3MoodleLab\Output;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Api\IOutput;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\ClientStack\GlobalChatbotLauncher\GlobalChatbotLauncherBootstrap;
use Base3\Base3MoodleLab\Service\MoodleChatbotConfiguration;

/** Supplies the Moodle endpoint and docking targets to the shared launcher bootstrap. */
final class Base3MoodleGlobalChatbotLauncherOutput implements IOutput {

	public function __construct(
		private readonly ILinkTargetService $linkTargetService,
		private readonly GlobalChatbotLauncherBootstrap $launcher,
		private readonly IAuthorizationService $authorization
	) {}

	public static function getName(): string {
		return 'base3moodleglobalchatbotlauncheroutput';
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if ($out !== 'html') return '';

		$identity = [
			'config_group' => MoodleChatbotConfiguration::GLOBAL_CHATBOT_GROUP,
			'config_name' => MoodleChatbotConfiguration::GLOBAL_CHATBOT_NAME
		];
		$data = rtrim(strtr(base64_encode(json_encode($identity, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
		$url = $this->linkTargetService->getLink(
			['name' => 'chatbotdisplay', 'out' => 'html'],
			['base3_display_data' => $data]
		);

		return $this->launcher->renderAuthorized(
			$this->authorization,
			$url,
			$identity['config_group'],
			$identity['config_name'],
			[
				'dock_target' => 'body',
				'dock_header_target' => 'nav.navbar.fixed-top'
			]
		);
	}
}
