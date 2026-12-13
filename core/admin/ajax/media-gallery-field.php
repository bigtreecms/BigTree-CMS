<?php
	// Columns and media settings must be the server-signed ones drawn by the media gallery field type
	$definition = BigTreeAdmin::verifyFieldDefinition($_POST["definition"] ?? "", $_POST["signature"] ?? "");

	if (!is_array($definition)) {
		header($_SERVER["SERVER_PROTOCOL"]." 403 Forbidden");
		die("This form has expired. Please reload the page and try again.");
	}

	$settings = is_array($definition["settings"] ?? null) ? $definition["settings"] : [];
	$settings["validation"] = "required";
	$columns = is_array($definition["columns"] ?? null) ? $definition["columns"] : [];
	$type = $_POST["type"] ?? "";
	
	// If we're using a preset, the prefix may be there
	if (!empty($settings["preset"])) {
		if (!isset($bigtree["media_settings"])) {
			$bigtree["media_settings"] = BigTreeJSONDB::get("config", "media-settings");
		}
		
		$preset = $bigtree["media_settings"]["presets"][$settings["preset"]];
		
		if (!empty($preset["min_width"])) {
			$settings["min_width"] = $preset["min_width"];
		}
		
		if (!empty($preset["min_height"])) {
			$settings["min_height"] = $preset["min_height"];
		}
	}
	
	// We're going to fake post data here so it includes properly in the form
	if (isset($_POST["data"])) {
		$origin_data = json_decode(base64_decode($_POST["data"]), true);
		$type = $origin_data["type"];
		$data = $origin_data["info"];
		
		if ($type == "photo") {
			$data["*photo"] = $origin_data["image"];
		} else {
			$type = $origin_data["video"]["service"];
			
			if ($type == "local") {
				$data["*localvideo"] = $origin_data["video"]["url"];
				$data["*photo"] = $origin_data["image"];
			} else {
				$data["*video"] = $origin_data["video"];
				$data["*video"]["image"] = $origin_data["image"];
			}
		}
		
		// Do weird things to get the values set properly
		$weird_data = [];
		
		foreach ($data as $key => $val) {
			$weird_data["info][".$key] = $val;
		}
		
		$_POST["data"] = base64_encode(json_encode($weird_data));
	}
	
	if ($type == "photo") {
		$field = [
			"id" => "*photo",
			"type" => "image",
			"title" => "Photo",
			"settings" => $settings
		];
		
		if ($settings["min_width"] && $settings["min_height"]) {
			$field["subtitle"] = "(min ".$settings["min_width"]."x".$settings["min_height"].")";
		}
	} elseif ($type == "local") {
		// Stick it on early - we're giving two fields here
		$field = [
			"id" => "*localvideo",
			"type" => "upload",
			"title" => "Video",
			"subtitle" => "(h264 file)",
			"settings" => '{"validation":"required"}'
		];
		array_unshift($columns, $field);
		
		// Second field for the cover photo
		$field = [
			"id" => "*photo",
			"type" => "image",
			"title" => "Cover Photo",
			"settings" => $settings
		];
		
		if ($settings["min_width"] && $settings["min_height"]) {
			$field["subtitle"] = "(min ".$settings["min_width"]."x".$settings["min_height"].")";
		}
	} else {
		$field = [
			"id" => "*video",
			"type" => "video",
			"title" => "Video URL",
			"subtitle" => "(include http://)",
			"settings" => ["validation" => "link required"]
		];
	}
	
	// Matrix expects this to be encoded
	$field["settings"] = json_encode($field["settings"]);
	
	// Add our media field
	array_unshift($columns, $field);
	
	// Ensure all of our columns are real
	$clean_columns = [];
	
	foreach ($columns as $column) {
		if ($column["id"]) {
			$column["id"] = "info][".$column["id"];
			$clean_columns[] = $column;
		}
	}
	
	$bigtree["matrix_definition"] = ["columns" => $clean_columns];
	
	include SERVER_ROOT."core/admin/ajax/matrix-field.php";
