<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		['name' => 'item_api#index', 'url' => '/api/items', 'verb' => 'GET'],
		['name' => 'item_api#create', 'url' => '/api/items', 'verb' => 'POST'],
		['name' => 'item_api#export', 'url' => '/api/items/export.csv', 'verb' => 'GET'],
		['name' => 'item_api#show', 'url' => '/api/items/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'item_api#update', 'url' => '/api/items/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'item_api#destroy', 'url' => '/api/items/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
		['name' => 'item_api#photo', 'url' => '/api/items/{id}/photo', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'item_api#uploadPhoto', 'url' => '/api/items/{id}/photo', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
		['name' => 'item_api#deletePhoto', 'url' => '/api/items/{id}/photo', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
	],
];
