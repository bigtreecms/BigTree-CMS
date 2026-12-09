<?php
	$ai_service = new BigTreeAIService;
	$active = $ai_service->Service ?: "none";

	$descriptions = [
		"openai" => '<a href="https://platform.openai.com/" target="_blank">OpenAI</a> API keys can be created on the API Keys page of the OpenAI platform dashboard.',
		"anthropic" => '<a href="https://platform.claude.com/" target="_blank">Anthropic</a> API keys can be created on the API Keys page of the Claude Console.',
		"google" => '<a href="https://aistudio.google.com/" target="_blank">Google Gemini</a> API keys can be created in Google AI Studio.',
		"xai" => '<a href="https://console.x.ai/" target="_blank">xAI</a> API keys can be created on the API Keys page of the xAI console.',
		"meta" => '<a href="https://dev.meta.ai/" target="_blank">Meta Model API</a> keys can be created in the Meta Model API dashboard (public preview for US developers). Avoid "-contributor" models: Meta uses data sent to them to improve its products.'
	];
?>
<div class="container">
	<header>
		<nav class="left">
			<a href="#none_tab"<?php if ($active == "none") { ?> class="active"<?php } ?>>Disabled</a>
			<?php foreach (BigTreeAIService::$Services as $key => $name) { ?>
			<a href="#<?=$key?>_tab"<?php if ($key == $active) { ?> class="active"<?php } ?>><?=$name?></a>
			<?php } ?>
		</nav>
	</header>
	<section id="none_tab"<?php if ($active != "none") { ?> style="display: none;"<?php } ?>>
		<p>No AI service will be used. Features that rely on AI, such as page change summaries, will fall back to simple non-AI behavior.</p>
		<form method="post" action="<?=DEVELOPER_ROOT?>ai/update/">
			<?php $admin->drawCSRFToken() ?>
			<input type="hidden" name="service" value="" />
		</form>
	</section>
	<?php foreach (BigTreeAIService::$Services as $key => $name) { ?>
	<section id="<?=$key?>_tab"<?php if ($key != $active) { ?> style="display: none;"<?php } ?>>
		<p><?=$descriptions[$key]?></p>
		<p>Page content is sent to <?=$name?> when generating AI features such as page change summaries. Make sure this is permitted by your organization's data policies.</p>
		<hr />
		<form method="post" action="<?=DEVELOPER_ROOT?>ai/update/">
			<?php $admin->drawCSRFToken() ?>
			<input type="hidden" name="service" value="<?=$key?>" />
			<fieldset>
				<label for="<?=$key?>_key">API Key</label>
				<input type="password" id="<?=$key?>_key" name="<?=$key?>_key" value="<?=htmlspecialchars($ai_service->Settings[$key."_key"] ?? "")?>" autocomplete="off" />
			</fieldset>
			<fieldset>
				<label for="<?=$key?>_model">Model <small>(leave blank to use the default: <?=BigTreeAIService::$DefaultModels[$key]?>)</small></label>
				<input type="text" id="<?=$key?>_model" name="<?=$key?>_model" value="<?=htmlspecialchars($ai_service->Settings[$key."_model"] ?? "")?>" placeholder="<?=BigTreeAIService::$DefaultModels[$key]?>" />
			</fieldset>
		</form>
	</section>
	<?php } ?>
	<footer>
		<a class="button submit blue" href="#">Set AI Service</a>
		<p>A short test request is sent to the selected service when you save. The selected service is used by BigTree's AI features as well as when your code calls BigTreeAIService's "complete" method.</p>
		<?php if ($ai_service->isConfigured()) { ?>
		<p><a href="<?=DEVELOPER_ROOT?>ai/regenerate/">Regenerate change summaries for existing page revisions</a></p>
		<?php } ?>
	</footer>
</div>
<script>
	BigTreeFormNavBar.init();
	$(".container .submit").click(function(ev) {
		ev.preventDefault();
		$(".container section:visible form").submit();
	});
</script>
