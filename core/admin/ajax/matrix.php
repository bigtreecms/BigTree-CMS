<?php
	// Column definitions must be the server-signed ones drawn by the matrix field type, never client-supplied
	$definition = $bigtree["matrix_definition"] ?? BigTreeAdmin::verifyFieldDefinition($_POST["definition"] ?? "", $_POST["signature"] ?? "");

	if (!is_array($definition) || !isset($definition["columns"]) || !is_array($definition["columns"])) {
		header($_SERVER["SERVER_PROTOCOL"]." 403 Forbidden");
		die("This form has expired. Please reload the page and try again.");
	}

	$key = (string) ($_POST["key"] ?? "");
	$count = intval($_POST["count"] ?? 0);

	if (preg_match('/["\'<>&]/', $key)) {
		header($_SERVER["SERVER_PROTOCOL"]." 400 Bad Request");
		die();
	}

	$tabindex = intval($_POST["tab_index"] ?? 1);
	$cached_types = $admin->getCachedFieldTypes();

	$bigtree["field_types"] = $cached_types["callouts"];
	$bigtree["field_namespace"] = uniqid("callout_field_");
	$bigtree["html_fields"] = [];
	$bigtree["simple_html_fields"] = [];
	$bigtree["matrix_columns"] = $definition["columns"];

	if (!empty($_POST["front_end_editor"]) && $_POST["front_end_editor"] != "false") {
		define("BIGTREE_FRONT_END_EDITOR", true);
	}
?>
<div class="inner">
	<span class="icon_sort"></span>
	<p class="multi_widget_entry_title">New Entry</p>
	<a href="#" class="icon_delete"></a>
	<a href="#" class="icon_edit"></a>
</div>
	
<div class="matrix_entry_fields">
	<?php
		foreach ($bigtree["matrix_columns"] as $resource) {
			if (!empty($resource["settings"])) {
				$settings = is_array($resource["settings"]) ? $resource["settings"] : @json_decode($resource["settings"], true);
			} else if (!empty($resource["options"])) {
				$settings = is_array($resource["options"]) ? $resource["options"] :@json_decode($resource["options"], true);
			} else {
				$settings = [];
			}
			
			if (!is_array($settings)) {
				$settings = [];
			}

			if (empty($settings["directory"])) {
				$settings["directory"] = "files/pages/";
			}

			$field = [
				"type" => $resource["type"],
				"title" => $resource["title"] ?? "",
				"subtitle" => $resource["subtitle"] ?? "",
				"key" => $key."[$count][".$resource["id"]."]",
				"tabindex" => $tabindex,
				"settings" => $settings,
				"matrix_title_field" => !empty($resource["display_title"]),
				"has_value" => false,
				"value" => "",
			];

			BigTreeAdmin::drawField($field);
		}
	?>

	<button class="matrix_collapse button green">Done Editing</button>
</div>
<?php
	if (count($bigtree["html_fields"]) || count($bigtree["simple_html_fields"])) {
		$bigtree["html_editor_height"] = 365;
		include BigTree::path("admin/layouts/_html-field-loader.php");
	}
	
	include BigTree::path("admin/layouts/_ajax-ready-loader.php");
?>