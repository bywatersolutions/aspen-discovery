<?php

require_once ROOT_DIR . '/sys/CurlWrapper.php';

/**
 * Purges Cloudflare edge cache by Cache-Tag.
 *
 * Does nothing when [Cloudflare] zoneId/apiToken are not configured.
 */
class CloudFlareCachePurger {
	private const API_BASE_URL = 'https://api.cloudflare.com/client/v4/zones/';
	private const MAX_TAGS_PER_CALL = 30;


	public static function getCoverTag(string $type, string $id): string {
		global $configArray;
		$site = strtolower($configArray['Site']['siteName'] ?? 'default');
		return 'cover-' . md5($site . ':' . strtolower($type) . ':' . $id);
	}


	public static function purgeCovers(array $records): void {
		global $configArray;
		$zoneId = $configArray['Cloudflare']['zoneId'] ?? '';
		$apiToken = $configArray['Cloudflare']['apiToken'] ?? '';
		if ($zoneId === '' || $apiToken === '') {
			return;
		}

		$tags = [];
		foreach ($records as [$recordType, $recordId]) {
			if ($recordType !== '' && $recordId !== '') {
				$tags[] = self::getCoverTag($recordType, $recordId);
			}
		}

		$tags = array_unique($tags);

		$url = self::API_BASE_URL . $zoneId . '/purge_cache';

		foreach (array_chunk($tags, self::MAX_TAGS_PER_CALL) as $batch) {
			self::sendPurge($url, $apiToken, $batch);
		}
	}

	private static function sendPurge(string $url, string $apiToken, array $tags): void {
		global $logger;

		$curl = new CurlWrapper();
		$curl->setTimeout(3);
		$curl->setConnectTimeout(2);
		$curl->addCustomHeaders([
			'Authorization: Bearer ' . $apiToken,
			'Content-Type: application/json',
		], true);

		$curl->setOption(CURLOPT_SSL_VERIFYPEER, true);
		$curl->setOption(CURLOPT_SSL_VERIFYHOST, 2);

		$response = json_decode($curl->curlPostBodyData($url, ['tags' => $tags]) ?: '', true);

		if (empty($response['success'])) {
			$logger->log('Cloudflare purge failed for tags [' . implode(',', $tags) . ']: ' . json_encode($response['errors'] ?? 'no response'), Logger::LOG_ERROR);
		}

	}
}