<?php
	$security_policy = $cms->getSetting("bigtree-internal-security-policy");
	$ip_errors = [];

	// A save was rejected for invalid IP rules: redraw the form as it was submitted
	if (!empty($_SESSION["bigtree_admin"]["security_policy_errors"])) {
		$ip_errors = $_SESSION["bigtree_admin"]["security_policy_errors"];
		$security_policy = array_intersect_key((array) ($_SESSION["bigtree_admin"]["security_policy_saved"] ?? []), array_flip([
			"user_fails", "ip_fails", "password", "two_factor", "remember_disabled", "logout_all", "allowed_ips", "banned_ips"
		]));

		unset($_SESSION["bigtree_admin"]["security_policy_errors"]);
		unset($_SESSION["bigtree_admin"]["security_policy_saved"]);
	}

	$two_factor = false;
	$remember_disabled = false;
	$logout_all = false;
	BigTree::globalizeArray($security_policy,"htmlspecialchars");

	if (!empty($bigtree["config"]["session_handler"]) && $bigtree["config"]["session_handler"] == "db") {
		$session_handler = "db";
	} else {
		$session_handler = "default";
	}

	// Detect a proxy / load balancer in front of BigTree that isn't listed in trusted_proxies.
	// Without it, every visitor appears to come from the proxy's address, so an IP ban would ban everyone.
	$detected_ip = BigTree::remoteIP();
	$connecting_ip = $_SERVER["REMOTE_ADDR"] ?? "";
	$legacy_ip_detection = !isset($bigtree["config"]["trusted_proxies"]);
	$untrusted_proxy = false;

	if (!$legacy_ip_detection && !BigTree\IP::matchesAny($connecting_ip, $bigtree["config"]["trusted_proxies"])) {
		foreach (["HTTP_X_FORWARDED_FOR", "HTTP_FORWARDED", "HTTP_X_REAL_IP", "HTTP_CF_CONNECTING_IP", "HTTP_TRUE_CLIENT_IP", "HTTP_CLIENT_IP"] as $forwarding_header) {
			if (!empty($_SERVER[$forwarding_header])) {
				$untrusted_proxy = true;
				break;
			}
		}
	}
?>
<div class="container" id="security_settings">
	<form method="post" action="<?=DEVELOPER_ROOT?>security/update/">
		<?php $admin->drawCSRFToken() ?>
		<section>
			<div class="contain">
				<div class="left">
					<h3>Failed Logins</h3>
					<p>Rules to prevent brute forcing of passwords.</p>
					<fieldset class="rule">
						<input type="text" name="user_fails[count]" value="<?=$user_fails["count"] ?? ""?>" /> failed logins for a given <strong>user</strong> over <br />
						<input type="text" name="user_fails[time]" value="<?=$user_fails["time"] ?? ""?>" /> minutes leads to a ban of the <strong>user</strong> for <br />
						<input type="text" name="user_fails[ban]" value="<?=$user_fails["ban"] ?? ""?>" /> <strong>minutes</strong> or until a password reset
					</fieldset>
					<fieldset class="rule">
						<input type="text" name="ip_fails[count]" value="<?=$ip_fails["count"] ?? ""?>" /> failed logins for a given <strong>IP address</strong> over <br />
						<input type="text" name="ip_fails[time]" value="<?=$ip_fails["time"] ?? ""?>" /> minutes leads to a ban of the <strong>IP address</strong> for <br />
						<input type="text" name="ip_fails[ban]" value="<?=$ip_fails["ban"] ?? ""?>" /> <strong>hours</strong>
					</fieldset>
					<br />
					<h3>Passwords</h3>
					<fieldset>
						<input type="checkbox" id="security_settings_field_send_invites" name="password[invitations]"<?php if (!empty($password["invitations"])) { ?> checked<?php } ?>>
						<label class="for_checkbox" for="security_settings_field_send_invites">Send Invitations for Users to Set Initial Password</label>
					</fieldset>
					<fieldset>
						<input type="checkbox" id="security_settings_field_mixed_case" name="password[mixedcase]"<?php if (!empty($password["mixedcase"])) { ?> checked="checked"<?php } ?> />
						<label for="security_settings_field_mixed_case" class="for_checkbox">Require Mixed-Case <small>(both lowercase and uppercase characters)</small></label>
					</fieldset>
					<fieldset>
						<input id="security_settings_field_require_numbers" type="checkbox" name="password[numbers]"<?php if (!empty($password["numbers"])) { ?> checked="checked"<?php } ?> />
						<label for="security_settings_field_require_numbers" class="for_checkbox">Require Numbers</label>
					</fieldset>
					<fieldset>
						<input id="security_settings_field_nonalphanumeric" type="checkbox" name="password[nonalphanumeric]"<?php if (!empty($password["nonalphanumeric"])) { ?> checked="checked"<?php } ?> />
						<label for="security_settings_field_nonalphanumeric" class="for_checkbox">Require Non-Alphanumeric Characters <small>(i.e. $ # ^ *)</small></label>
					</fieldset>
					<fieldset>
						<label for="security_settings_field_password_length">Minimum Password Length <small>(leave blank or 0 to have no restriction)</small></label>
						<input id="security_settings_field_password_length" type="text" name="password[length]" value="<?=$password["length"] ?? ""?>" />
					</fieldset>
					<br />
					<h3>Login Options</h3>
					<fieldset>
						<input id="security_settings_field_google_authenticator" type="checkbox" name="two_factor" value="google"<?php if ($two_factor == "google") { ?> checked<?php } ?>>
						<label for="security_settings_field_google_authenticator" class="for_checkbox">Enable Two-Factor Authentication via Google Authenticator</label>
					</fieldset>
					<fieldset>
						<input id="security_settings_field_disable_remember" type="checkbox" name="remember_disabled" value="on"<?php if ($remember_disabled == "on") { ?> checked<?php } ?>>
						<label for="security_settings_field_disable_remember" class="for_checkbox">Disable "Remember Me" Function</label>
					</fieldset>
					<?php
						if ($session_handler == "db") {
					?>
					<fieldset>
						<input id="security_settings_field_logout_all" type="checkbox" name="logout_all" value="on"<?php if ($logout_all == "on") { ?> checked<?php } ?>>
						<label for="security_settings_field_logout_all" class="for_checkbox">Logout All Users Sessions When User Clicks Logout</label>
					</fieldset>
					<?php
						}
					?>
				</div>
				<div class="right">
					<?php
						if ($legacy_ip_detection) {
					?>
					<div class="alert">
						<span></span>
						<p>
							<strong>Spoofable IP Detection</strong>
							<code>$bigtree["config"]["trusted_proxies"]</code> isn't set in /custom/environment.php, so BigTree trusts forwarding headers such as X-Forwarded-For from any client.
							Anyone can use them to get past the allowed IP ranges or avoid IP bans.
							Set it to your load balancer / proxy / CDN addresses, or to <code>[]</code> if visitors connect to BigTree directly.
						</p>
					</div>
					<?php
						} elseif ($untrusted_proxy) {
					?>
					<div class="alert">
						<span></span>
						<p>
							<strong>Proxy Not Trusted</strong>
							This request came from <?=htmlspecialchars($connecting_ip)?> with a forwarding header, which usually means a load balancer, proxy or CDN sits in front of BigTree.
							If so, add its address to <code>$bigtree["config"]["trusted_proxies"]</code> in /custom/environment.php. Until then every visitor appears to come from the proxy's address, so IP bans and allowed IP ranges apply to everyone at once.
						</p>
					</div>
					<?php
						}
					?>
					<p>BigTree sees your IP address as <strong><?=htmlspecialchars((string) $detected_ip)?></strong>.</p>
					<fieldset<?php if (!empty($ip_errors["allowed_ips"])) { ?> class="form_error"<?php } ?>>
						<h3>Allowed IP Ranges</h3>
						<p>Enter IP address ranges below to restrict login access (IPv4 or IPv6, one per line).<br />Each line can be a single address, a CIDR block (e.g. 192.168.1.0/24 or 2001:db8::/48), or two addresses separated by a comma that mark the beginning and end of a range.</p>
						<?php if (!empty($ip_errors["allowed_ips"])) { ?><p class="form_error_reason"><?=htmlspecialchars($ip_errors["allowed_ips"])?></p><?php } ?>
						<textarea name="allowed_ips" placeholder="i.e. 192.168.1.0/24"><?=$allowed_ips ?? ""?></textarea>
					</fieldset>
					<fieldset<?php if (!empty($ip_errors["banned_ips"])) { ?> class="form_error"<?php } ?>>
						<h3>Permanent Ban List</h3>
						<p>Include a list of IP addresses you wish to permanently ban from logging into the admin area (one per line).<br />Single addresses, CIDR blocks, and comma-separated ranges are all accepted, for both IPv4 and IPv6.</p>
						<?php if (!empty($ip_errors["banned_ips"])) { ?><p class="form_error_reason"><?=htmlspecialchars($ip_errors["banned_ips"])?></p><?php } ?>
						<textarea name="banned_ips"><?=$banned_ips ?? ""?></textarea>
					</fieldset>

					<?php
						if ($session_handler == "db") {
					?>
					<a class="button red" href="<?=DEVELOPER_ROOT?>security/logout-all/">Logout All Users</a>
					<?php
						}
					?>
				</div>
			</div>
		</section>
		<footer>
			<input type="submit" class="button blue" value="Update Security Settings" />
		</footer>
	</form>
</div>