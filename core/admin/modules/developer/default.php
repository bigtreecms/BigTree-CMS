<?php
	/**
	 * @global BigTreeAdmin $admin
	 * @global BigTreeCMS $cms
	 */
	
	// Check whether our database is running the latest revision of BigTree or not.
	$current_revision = $cms->getSetting("bigtree-internal-revision");
	
	if ($current_revision < BIGTREE_REVISION && $admin->Level > 1) {
		BigTree::redirect(DEVELOPER_ROOT."upgrade/scripts/");
	}
	
	// Check for newer versions of BigTree
	$ignored_all = true;
	
	if (empty($_COOKIE["bigtree_admin"]["deferred_update"])) {
		$updates = array_filter((array)@json_decode(BigTree::cURL("https://www.bigtreecms.org/ajax/version-check/?current_version=".BIGTREE_VERSION,false,array(CURLOPT_CONNECTTIMEOUT => 1,CURLOPT_TIMEOUT => 5)),true));

		// See if we've ignored these updates
		$ignorable = array();
		
		foreach ($updates as $update) {
			if (empty($_COOKIE["bigtree_admin"]["ignored_update"][$update["version"]])) {
				$ignored_all = false;
			}
			
			$ignorable[] = $update["version"];
		}
	}
	
	// If we're ignoring updates through config, still ignore them
	if (!empty($bigtree["config"]["ignore_admin_updates"])) {
		$ignored_all = true;
	}

	// Updates are available and we didn't ignore them
	if (!$ignored_all && count($updates)) {
?>
<div class="container">
	<summary><h2>Update Available</h2></summary>
	<section>
		<p>You are currently running BigTree <?=BIGTREE_VERSION?>. The following update<?php if (count($updates) > 1) { ?>s are<?php } else { ?> is<?php } ?> available:</p>
		<ul>
			<?php
				foreach ($updates as $type => $update) {
					if (empty($_COOKIE["bigtree_admin"]["ignored_update"][$update["version"]])) {
			?>
			<li>
				<strong><?=$update["version"]?></strong> &mdash; Released <?=date("F j, Y",strtotime($update["release_date"]))?> &mdash; 
				<?php
					if ($type == "revision") {
						echo "This is a bugfix release and is recommended for all users.";
					} elseif ($type == "minor") {
						echo "This is a feature release. Though it should be backwards compatible it is recommended that you test the update on your development site before running it on your live site.";
					} elseif ($type == "major") {
						echo "This is a major update and is not backwards compatible. You must install this release manually.";
					}
				?>
			</li>
			<?php
					}
				}
			?>
		</ul>
	</section>
	<footer>
		<?php
			foreach ($updates as $type => $update) {
				if ($type != "major" && empty($_COOKIE["bigtree_admin"]["ignored_update"][$update["version"]])) {
		?>
		<a class="button<?php if ($type == "revision") { ?> blue<?php } ?>" href="<?=DEVELOPER_ROOT?>upgrade/init/?type=<?=$type?>">Upgrade To <?=$update["version"]?></a>
		<?php
				}
			}
		?>
		<a class="button" href="<?=DEVELOPER_ROOT?>upgrade/remind/">Remind Me In 1 Week</a>
		<a class="button red" href="<?=DEVELOPER_ROOT?>upgrade/ignore/?versions=<?=urlencode(json_encode($ignorable))?><?php $admin->drawCSRFTokenGET(); ?>">Ignore These Updates</a>
	</footer>
</div>
<?php
	} else {
		$admin->runHooks("markup", "developer-top");
?>
<div class="table">
	<summary><h2>Create</h2></summary>
	<section class="box_select_buttons">
		<a class="box_select" href="<?=DEVELOPER_ROOT?>templates/">
			<span class="templates"></span>
			<p>Templates</p>
		</a>
		
		<a class="box_select" href="<?=DEVELOPER_ROOT?>modules/">
			<span class="modules"></span>
			<p>Modules</p>
		</a>
		
		<a class="box_select" href="<?=DEVELOPER_ROOT?>callouts/">
			<span class="callouts"></span>
			<p>Callouts</p>
		</a>
		
		<a class="box_select" href="<?=DEVELOPER_ROOT?>field-types/">
			<span class="field_types"></span>
			<p>Field Types</p>
		</a>
		
		<a class="box_select" href="<?=DEVELOPER_ROOT?>feeds/">
			<span class="feeds"></span>
			<p>Feeds</p>
		</a>
		
		<a class="box_select" href="<?=DEVELOPER_ROOT?>settings/">
			<span class="settings"></span>
			<p>Settings</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>extensions/">
			<span class="package"></span>
			<p>Extensions</p>
		</a>
		<?php
			$admin->runHooks("markup", "developer-buttons-create");
		?>
	</section>
</div>

<div class="table">
	<summary><h2>Configure</h2></summary>
	<section class="box_select_buttons">
		<a class="box_select" href="<?=DEVELOPER_ROOT?>cloud-storage/">
			<span class="cloud"></span>
			<p>Cloud Storage</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>payment-gateway/">
			<span class="payment"></span>
			<p>Payment Gateway</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>analytics/">
			<span class="analytics"></span>
			<p>Analytics</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>geocoding/">
			<span class="geocoding"></span>
			<p>Geocoding</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>ai/">
			<span class="ai"></span>
			<p>AI Service</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>email/">
			<span class="messages"></span>
			<p>Email Delivery</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>services/">
			<span class="api"></span>
			<p>Service APIs</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>media/">
			<span class="images"></span>
			<p>Media Presets</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>files/">
			<span class="files"></span>
			<p>File Metadata</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>security/">
			<span class="lock"></span>
			<p>Security</p>
		</a>
		<?php
			$admin->runHooks("markup", "developer-buttons-configure");
		?>
	</section>
</div>

<div class="table">
	<summary><h2>Debug</h2></summary>
	<section class="box_select_buttons">
		<a class="box_select" href="<?=DEVELOPER_ROOT?>status/">
			<span class="vitals"></span>
			<p>Site Status</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>audit/">
			<span class="trail"></span>
			<p>Audit Trail</p>
		</a>
		<a class="box_select" href="<?=DEVELOPER_ROOT?>user-emulator/">
			<span class="users"></span>
			<p>User Emulator</p>
		</a>
		<?php
			$admin->runHooks("markup", "developer-buttons-debug");
		?>
	</section>
</div>
<?php
		$admin->runHooks("markup", "developer-bottom");
	}
?>