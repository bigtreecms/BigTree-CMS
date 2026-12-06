<?php
	// BigTree 4.6 -- IPv6 support for login attempts and bans

	// The old signed INT(11) columns couldn't hold IPv4 addresses from 128.0.0.0 up and stored every IPv6 address as 0,
	// so existing rows are unreliable. Attempts and bans are short-lived, so clear them rather than convert them.
	SQL::query("TRUNCATE TABLE `bigtree_login_attempts`");
	SQL::query("DELETE FROM `bigtree_login_bans` WHERE `user` IS NULL");
	SQL::query("UPDATE `bigtree_login_bans` SET `ip` = NULL");

	// Packed inet_pton() values: 4 bytes for IPv4, 16 bytes for IPv6 (IPv6 is stored as its /64 network)
	SQL::query("ALTER TABLE `bigtree_login_attempts` MODIFY COLUMN `ip` VARBINARY(16) DEFAULT NULL, ADD KEY `ip_timestamp` (`ip`, `timestamp`)");
	SQL::query("ALTER TABLE `bigtree_login_bans` MODIFY COLUMN `ip` VARBINARY(16) DEFAULT NULL, ADD KEY `ip_expires` (`ip`, `expires`)");

	echo BigTree::json([
		"complete" => true,
		"response" => "Upgrading to BigTree 4.6 (IPv6 login security)"
	]);

	$admin->updateInternalSettingValue("bigtree-internal-revision", 504);
