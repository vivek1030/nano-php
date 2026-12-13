<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Attributes\DeleteMapping;
use App\Core\Attributes\GetMapping;
use App\Core\Attributes\PatchMapping;
use App\Core\Attributes\PostMapping;
use App\Core\Attributes\PutMapping;
use App\Core\Attributes\RequestMapping;
use App\Core\Attributes\RestController;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;

/**
 * Sample stateless REST API controller demonstrating #[RestController] and request validation.
 */
#[RestController]
#[RequestMapping('/api/items')]
final class ItemController extends Controller
{
    /** @var array<int, array{id: int, name: string, category: string, priority: int}> */
    private const SAMPLE_ITEMS = [
        1 => ['id' => 1, 'name' => 'Spring Boot Style Router', 'category' => 'routing', 'priority' => 1],
        2 => ['id' => 2, 'name' => 'Master Layout & Partials', 'category' => 'view', 'priority' => 2],
        3 => ['id' => 3, 'name' => 'Request Validator', 'category' => 'core', 'priority' => 1],
    ];

    #[GetMapping('')]
    public function index(Request $request): array
    {
        $category = $request->query('category');
        $items = array_values(self::SAMPLE_ITEMS);

        if (is_string($category) && $category !== '') {
            $items = array_values(array_filter(
                $items,
                static fn (array $item): bool => $item['category'] === $category
            ));
        }

        return [
            'items' => $items,
            'count' => count($items),
        ];
    }

    #[GetMapping('/{id}')]
    public function show(int $id): Response
    {
        if (!isset(self::SAMPLE_ITEMS[$id])) {
            return $this->json([
                'error' => 'Not Found',
                'message' => "Item {$id} does not exist.",
            ], 404);
        }

        return $this->json(['item' => self::SAMPLE_ITEMS[$id]]);
    }

    #[PostMapping('')]
    public function store(Request $request): Response
    {
        $validated = $this->validate($request, [
            'name' => 'required|string|min:2|max:80',
            'category' => 'required|in:core,view,routing',
            'priority' => 'nullable|int|between:1,5',
        ]);

        $created = [
            'id' => 4,
            'name' => trim((string) $validated['name']),
            'category' => (string) $validated['category'],
            'priority' => isset($validated['priority']) ? (int) $validated['priority'] : 3,
        ];

        return $this->json([
            'message' => 'Item created.',
            'item' => $created,
        ], 201);
    }

    #[PutMapping('/{id}')]
    public function replace(int $id, Request $request): Response
    {
        if (!isset(self::SAMPLE_ITEMS[$id])) {
            return $this->json(['error' => 'Not Found', 'message' => "Item {$id} does not exist."], 404);
        }

        $validated = $this->validate($request, [
            'name' => 'required|string|min:2|max:80',
            'category' => 'required|in:core,view,routing',
            'priority' => 'required|int|between:1,5',
        ]);

        return $this->json([
            'message' => 'Item replaced.',
            'item' => [
                'id' => $id,
                'name' => trim((string) $validated['name']),
                'category' => (string) $validated['category'],
                'priority' => (int) $validated['priority'],
            ],
        ]);
    }

    #[PatchMapping('/{id}')]
    public function update(int $id, Request $request): Response
    {
        if (!isset(self::SAMPLE_ITEMS[$id])) {
            return $this->json(['error' => 'Not Found', 'message' => "Item {$id} does not exist."], 404);
        }

        $validated = $this->validate($request, [
            'name' => 'string|min:2|max:80',
            'category' => 'in:core,view,routing',
            'priority' => 'int|between:1,5',
        ]);

        $updated = array_merge(self::SAMPLE_ITEMS[$id], $validated);
        if (isset($updated['priority'])) {
            $updated['priority'] = (int) $updated['priority'];
        }

        return $this->json([
            'message' => 'Item updated.',
            'item' => $updated,
        ]);
    }

    #[DeleteMapping('/{id}')]
    public function destroy(int $id): Response
    {
        if (!isset(self::SAMPLE_ITEMS[$id])) {
            return $this->json(['error' => 'Not Found', 'message' => "Item {$id} does not exist."], 404);
        }

        return $this->json([
            'message' => "Item {$id} deleted.",
        ]);
    }
}
