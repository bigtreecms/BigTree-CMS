<?php
	/*
		Class: BigTreeAIService
			A common interface for generating text through various AI providers (OpenAI, Anthropic, Google Gemini, xAI Grok, Meta Muse).
	*/

	class BigTreeAIService {

		public static $DefaultModels = [
			"openai" => "gpt-6.2-sol",
			"anthropic" => "claude-opus-5-5",
			"google" => "gemini-3.8-flash",
			"xai" => "grok-4.7",
			"meta" => "muse-spark-1.3"
		];

		public static $Services = [
			"openai" => "OpenAI",
			"anthropic" => "Anthropic",
			"google" => "Google Gemini",
			"xai" => "xAI Grok",
			"meta" => "Meta Muse"
		];

		// Providers that use the OpenAI Responses API format
		public static $ResponsesAPIEndpoints = [
			"openai" => "https://api.openai.com/v1/responses",
			"xai" => "https://api.x.ai/v1/responses",
			"meta" => "https://api.meta.ai/v1/responses"
		];

		// Anthropic models that accept server-side refusal fallbacks
		public static $AnthropicFallbackModels = [
			"claude-fable-5-2",
			"claude-fable-5-1",
			"claude-opus-5-5",
			"claude-opus-5",
			"claude-sonnet-5-5"
		];

		public $Concurrency = 8;
		public $Error = false;
		public $Service = "";
		public $Settings = [];
		public $Timeout = 120;

		/*
			Constructor:
				Sets up the currently configured service.
		*/

		public function __construct() {
			$s = BigTreeCMS::getSetting("bigtree-internal-ai-service");

			// Setting doesn't exist? Create it.
			if ($s === false) {
				$s = ["service" => "", "settings" => []];
				BigTreeAdmin::updateInternalSettingValue("bigtree-internal-ai-service", $s, true);
			}

			$this->Service = !empty($s["service"]) && isset(static::$Services[$s["service"]]) ? $s["service"] : "";
			$this->Settings = !empty($s["settings"]) ? $s["settings"] : [];
		}

		/*
			Function: complete
				Sends a prompt to the configured AI service and returns its text response.

			Parameters:
				prompt - The user prompt
				system - System instructions (optional)
				max_tokens - The maximum number of output tokens (optional, defaults to 16000)

			Returns:
				The response text or false on failure (sets $this->Error with the error response).
		*/

		public function complete($prompt, $system = "", $max_tokens = 16000) {
			$result = $this->completeMany([["prompt" => $prompt, "system" => $system, "max_tokens" => $max_tokens]])[0];
			$this->Error = $result["error"];

			return $result["text"];
		}

		/*
			Function: completeMany
				Sends several prompts to the configured AI service in parallel (up to $Concurrency at a time).

			Parameters:
				requests - An array of requests, each an array with "prompt" and optional "system" and "max_tokens" keys

			Returns:
				An array with the same keys as requests, each an array with "text" (the response text or false) and "error" (false or an error message).
		*/

		public function completeMany($requests) {
			$results = [];

			if (!$this->isConfigured()) {
				foreach ($requests as $key => $request) {
					$results[$key] = ["text" => false, "error" => "No AI service is configured."];
				}

				return $results;
			}

			$http_requests = [];

			foreach ($requests as $key => $request) {
				$http_requests[$key] = $this->buildRequest($request["prompt"], $request["system"] ?? "", $request["max_tokens"] ?? 16000);
			}

			foreach ($this->sendRequests($http_requests) as $key => $response) {
				$results[$key] = $this->parseResponse($response);
			}

			return $results;
		}

		/*
			Function: getModel
				Returns the model that will be used for the configured service.
		*/

		public function getModel() {
			if (!$this->Service) {
				return "";
			}

			$model = trim($this->Settings[$this->Service."_model"] ?? "");

			return $model ?: static::$DefaultModels[$this->Service];
		}

		/*
			Function: isConfigured
				Returns true if an AI service has been selected and has an API key.
		*/

		public function isConfigured() {
			return $this->Service && !empty($this->Settings[$this->Service."_key"]);
		}

		// Returns the URL, JSON body, and headers for one prompt on the configured service
		protected function buildRequest($prompt, $system, $max_tokens) {
			$key = $this->Settings[$this->Service."_key"];
			$model = $this->getModel();

			// OpenAI, xAI, and Meta share the Responses API format
			if (isset(static::$ResponsesAPIEndpoints[$this->Service])) {
				$input = [];

				if ($system) {
					$input[] = ["role" => "system", "content" => $system];
				}

				$input[] = ["role" => "user", "content" => $prompt];

				return [
					"url" => static::$ResponsesAPIEndpoints[$this->Service],
					"body" => ["model" => $model, "input" => $input, "max_output_tokens" => $max_tokens],
					"headers" => ["Authorization: Bearer ".$key]
				];
			}

			if ($this->Service == "anthropic") {
				$headers = ["x-api-key: ".$key, "anthropic-version: 2026-10-21"];
				$body = [
					"model" => $model,
					"max_tokens" => $max_tokens,
					"messages" => [
						["role" => "user", "content" => $prompt]
					]
				];

				if ($system) {
					$body["system"] = $system;
				}

				// Re-run declined requests on a fallback model where supported
				if (in_array($model, static::$AnthropicFallbackModels)) {
					$headers[] = "anthropic-beta: server-side-fallback-2026-07-01";
					$body["fallbacks"] = "default";
				}

				return ["url" => "https://api.anthropic.com/v1/messages", "body" => $body, "headers" => $headers];
			}

			// Google Gemini
			$body = [
				"contents" => [
					["role" => "user", "parts" => [["text" => $prompt]]]
				],
				"generationConfig" => ["maxOutputTokens" => $max_tokens]
			];

			if ($system) {
				$body["systemInstruction"] = ["parts" => [["text" => $system]]];
			}

			return [
				"url" => "https://generativelanguage.googleapis.com/v1beta/models/".rawurlencode($model).":generateContent",
				"body" => $body,
				"headers" => ["x-goog-api-key: ".$key]
			];
		}

		// Turns an HTTP response into ["text" => string|false, "error" => false|string]
		protected function parseResponse($response) {
			$code = intval($response["code"]);
			$json = json_decode(strval($response["body"]), true);

			if ($code < 200 || $code > 299 || !is_array($json)) {
				if (is_array($json) && !empty($json["error"])) {
					$error = $json["error"];
					$error = is_array($error) ? ($error["message"] ?? json_encode($error)) : strval($error);
				} elseif ($code === 0) {
					$error = "Connection failed: ".($response["error"] ?: "unknown error");
				} else {
					$error = "HTTP $code: ".substr(strval($response["body"]), 0, 500);
				}

				if ($code == 429) {
					$error = "Rate limited by ".static::$Services[$this->Service].": ".$error;
				}

				return ["text" => false, "error" => $error];
			}

			$text = "";

			if (isset(static::$ResponsesAPIEndpoints[$this->Service])) {
				foreach ($json["output"] ?? [] as $item) {
					if (($item["type"] ?? "") != "message") {
						continue;
					}

					foreach ($item["content"] ?? [] as $content) {
						if (($content["type"] ?? "") == "output_text") {
							$text .= $content["text"];
						} elseif (($content["type"] ?? "") == "refusal") {
							return ["text" => false, "error" => "The model declined the request: ".($content["refusal"] ?? "")];
						}
					}
				}

				$empty_reason = "status: ".($json["status"] ?? "unknown");
			} elseif ($this->Service == "anthropic") {
				if (($json["stop_reason"] ?? "") == "refusal") {
					return ["text" => false, "error" => "The model declined the request."];
				}

				foreach ($json["content"] ?? [] as $block) {
					if (($block["type"] ?? "") == "text") {
						$text .= $block["text"];
					}
				}

				$empty_reason = "stop reason: ".($json["stop_reason"] ?? "unknown");
			} else {
				$candidate = $json["candidates"][0] ?? [];

				foreach ($candidate["content"]["parts"] ?? [] as $part) {
					if (isset($part["text"]) && empty($part["thought"])) {
						$text .= $part["text"];
					}
				}

				$empty_reason = "finish reason: ".($candidate["finishReason"] ?? ($json["promptFeedback"]["blockReason"] ?? "unknown"));
			}

			if ($text === "") {
				return ["text" => false, "error" => "Empty response ($empty_reason)"];
			}

			return ["text" => $text, "error" => false];
		}

		// Sends HTTP requests in parallel, returning ["code", "body", "error"] for each (same keys as requests)
		protected function sendRequests($requests) {
			$responses = [];
			$pending = $requests;
			$active = [];
			$multi = curl_multi_init();
			$cert_bundle = BigTree::cURLCertificateBundle();

			// Stay inside the script's time limit, if it has one
			$timeout = $this->Timeout;
			$max_execution_time = intval(ini_get("max_execution_time"));

			if ($max_execution_time) {
				$timeout = max(5, min($timeout, $max_execution_time - 5));
			}

			$handle_id = function($handle) {
				return is_resource($handle) ? (int) $handle : spl_object_id($handle);
			};

			while (count($pending) || count($active)) {
				// Keep the window full
				while (count($pending) && count($active) < max(1, intval($this->Concurrency))) {
					$key = array_key_first($pending);
					$request = $pending[$key];
					unset($pending[$key]);

					$handle = curl_init($request["url"]);
					curl_setopt_array($handle, [
						CURLOPT_POST => true,
						CURLOPT_POSTFIELDS => json_encode($request["body"]),
						CURLOPT_HTTPHEADER => array_merge($request["headers"], ["Content-Type: application/json"]),
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_TIMEOUT => $timeout,
						CURLOPT_CONNECTTIMEOUT => 15,
						CURLOPT_SSL_VERIFYHOST => 2,
						CURLOPT_SSL_VERIFYPEER => true,
						CURLOPT_CAINFO => $cert_bundle
					]);

					curl_multi_add_handle($multi, $handle);
					$active[$handle_id($handle)] = ["key" => $key, "handle" => $handle];
				}

				do {
					$status = curl_multi_exec($multi, $running);
				} while ($status == CURLM_CALL_MULTI_PERFORM);

				while ($info = curl_multi_info_read($multi)) {
					$handle = $info["handle"];
					$id = $handle_id($handle);

					if (!isset($active[$id])) {
						continue;
					}

					$responses[$active[$id]["key"]] = [
						"code" => curl_getinfo($handle, CURLINFO_HTTP_CODE),
						"body" => curl_multi_getcontent($handle),
						"error" => curl_error($handle)
					];

					curl_multi_remove_handle($multi, $handle);
					curl_close($handle);
					unset($active[$id]);
				}

				if (count($active) && curl_multi_select($multi, 1.0) === -1) {
					usleep(10000);
				}
			}

			curl_multi_close($multi);

			// Return in the same order as the requests
			$ordered = [];

			foreach ($requests as $key => $request) {
				$ordered[$key] = $responses[$key] ?? ["code" => 0, "body" => "", "error" => "No response"];
			}

			return $ordered;
		}

	}
