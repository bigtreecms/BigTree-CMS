<?php
	use BigTree\Cache;
	use BigTree\RedisCache;
	use BigTree\GraphQL\TypeService;
	use BigTree\GraphQL\QueryService;
	use BigTree\GraphQL\CMS;
	use GraphQL\GraphQL;
	use GraphQL\Type\Schema;
	use GraphQL\Type\Definition\ObjectType;
	use GraphQL\Type\Definition\Type;
	use GraphQL\Validator\DocumentValidator;
	use GraphQL\Validator\Rules\QueryComplexity;
	use GraphQL\Validator\Rules\QueryDepth;

	header("Content-Type: application/json");
	
	// Register core GraphQL queries
	CMS::registerTypes();
	CMS::registerQueries();
	
	// Allow modules to register their own queries
	$modules = BigTreeJSONDB::getAll("modules");
	
	foreach ($modules as $module) {
		if (!empty($module["graphql"])) {
			if (method_exists($module["class"], "registerGraphQLTypes")) {
				call_user_func([$module["class"], "registerGraphQLTypes"]);
			}
			
			if (method_exists($module["class"], "registerGraphQLMethods")) {
				call_user_func([$module["class"], "registerGraphQLMethods"]);
			}
		}
	}
	
	// Include required API files that can define their own queries
	$custom_api = BigTree::directoryContents(SERVER_ROOT."custom/inc/api/", true, "php");
	
	foreach ($custom_api as $file) {
		include $file;
	}
	
	$queryType = new ObjectType([
		'name' => 'Query',
		'fields' => QueryService::$Queries["query"],
	]);

	$output = null;
	$schema = new Schema(['query' => $queryType]);

	// The API is public, so cap the work a single request can cause. Each limit can be overridden in custom/settings.php.
	$max_request_size = intval($bigtree["config"]["graphql_max_request_size"] ?? 16384);
	$max_depth = intval($bigtree["config"]["graphql_max_depth"] ?? 15);
	$max_complexity = intval($bigtree["config"]["graphql_max_complexity"] ?? 500);

	$rawInput = file_get_contents('php://input', false, null, 0, $max_request_size + 1);

	if ($rawInput !== false && strlen($rawInput) > $max_request_size) {
		http_response_code(413);
		die(json_encode(['errors' => [['message' => "Request exceeds the maximum size of $max_request_size bytes."]]]));
	}

	$validation_rules = array_merge(DocumentValidator::allRules(), [
		new QueryDepth($max_depth),
		new QueryComplexity($max_complexity),
	]);

	$input = json_decode($rawInput, true);
	$query = $input['query'] ?? "";
	$variableValues = $input['variables'] ?? null;

	if (empty($bigtree["config"]["debug"])) {
		$hash = sha1($rawInput);

		if (!empty($bigtree["config"]["redis"])) {
			$cache = new RedisCache($bigtree["config"]["redis"], "graphql");
		} else {
			$cache = new Cache("graphql");
		}

		if ($cache->has($hash)) {
			header("BigTree-Cache-Hit: hit");
			die(json_encode($cache->get($hash)));
		}
	}

	try {
		header("BigTree-Cache-Hit: miss");

		$result = GraphQL::executeQuery($schema, $query, null, null, $variableValues, null, null, $validation_rules);
		$output = $result->toArray();

		// Don't cache failed queries so junk requests can't fill the cache
		if (empty($bigtree["config"]["debug"]) && empty($output["errors"])) {
			$cache->set($hash, $output);
		}
	} catch (Exception $e) {
		$output = ['errors' => [['message' => $e->getMessage()]]];
	}
	
	echo json_encode($output);
