<?php
	/**
	 * @global BigTreeAdmin $admin
	 */

	// Called by process-crops when it redirects somewhere other than finish-crops (e.g. the front-end editor)
	// so that the temporary source images and crop data are still cleaned up.
	$admin->verifyCSRFToken();
	$admin->cleanCrops($_POST["crop_key"]);
