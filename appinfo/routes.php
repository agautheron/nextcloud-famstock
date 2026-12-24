<?php

declare(strict_types=1);

$id = ['id' => '\d+'];

return [
	'routes' => [
		// web interface
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'page#item', 'url' => '/item/{id}', 'verb' => 'GET', 'requirements' => $id],

		// JSON API of the web interface (session + CSRF)
		['name' => 'item_api#categories', 'url' => '/api/categories', 'verb' => 'GET'],
		['name' => 'item_api#createCategory', 'url' => '/api/categories', 'verb' => 'POST'],
		['name' => 'item_api#index', 'url' => '/api/items', 'verb' => 'GET'],
		['name' => 'item_api#create', 'url' => '/api/items', 'verb' => 'POST'],
		['name' => 'item_api#export', 'url' => '/api/items/export.csv', 'verb' => 'GET'],
		['name' => 'item_api#importRead', 'url' => '/api/items/import/read', 'verb' => 'POST'],
		['name' => 'item_api#import', 'url' => '/api/items/import', 'verb' => 'POST'],
		['name' => 'item_api#show', 'url' => '/api/items/{id}', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'item_api#update', 'url' => '/api/items/{id}', 'verb' => 'PUT', 'requirements' => $id],
		['name' => 'item_api#destroy', 'url' => '/api/items/{id}', 'verb' => 'DELETE', 'requirements' => $id],
		['name' => 'item_api#photo', 'url' => '/api/items/{id}/photo', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'item_api#uploadPhoto', 'url' => '/api/items/{id}/photo', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'item_api#deletePhoto', 'url' => '/api/items/{id}/photo', 'verb' => 'DELETE', 'requirements' => $id],

		// administration (admin only)
		['name' => 'admin#categories', 'url' => '/admin/categories', 'verb' => 'GET'],
		['name' => 'admin#createCategory', 'url' => '/admin/categories', 'verb' => 'POST'],
		['name' => 'admin#reorderCategories', 'url' => '/admin/categories/order', 'verb' => 'PUT'],
		['name' => 'admin#updateCategory', 'url' => '/admin/categories/{id}', 'verb' => 'PUT', 'requirements' => $id],
		['name' => 'admin#deleteCategory', 'url' => '/admin/categories/{id}', 'verb' => 'DELETE', 'requirements' => $id],
		['name' => 'admin#setAllowedGroup', 'url' => '/admin/allowed-group', 'verb' => 'PUT'],
	],
	// OCS API for mobile clients: /ocs/v2.php/apps/famstock/api/v1/...
	'ocs' => [
		['name' => 'api_v1#categories', 'url' => '/api/v1/categories', 'verb' => 'GET'],
		['name' => 'api_v1#createCategory', 'url' => '/api/v1/categories', 'verb' => 'POST'],
		['name' => 'api_v1#updateCategory', 'url' => '/api/v1/categories/{id}', 'verb' => 'PUT', 'requirements' => $id],
		['name' => 'api_v1#items', 'url' => '/api/v1/items', 'verb' => 'GET'],
		['name' => 'api_v1#create', 'url' => '/api/v1/items', 'verb' => 'POST'],
		['name' => 'api_v1#show', 'url' => '/api/v1/items/{id}', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'api_v1#update', 'url' => '/api/v1/items/{id}', 'verb' => 'PUT', 'requirements' => $id],
		['name' => 'api_v1#destroy', 'url' => '/api/v1/items/{id}', 'verb' => 'DELETE', 'requirements' => $id],
		['name' => 'api_v1#photo', 'url' => '/api/v1/items/{id}/photo', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'api_v1#uploadPhoto', 'url' => '/api/v1/items/{id}/photo', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'api_v1#deletePhoto', 'url' => '/api/v1/items/{id}/photo', 'verb' => 'DELETE', 'requirements' => $id],
	],
];
