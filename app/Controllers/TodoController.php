<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Attributes\Controller as ControllerAttribute;
use App\Core\Attributes\GetMapping;
use App\Core\Attributes\PostMapping;
use App\Core\Attributes\RequestMapping;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validation\ValidationException;
use App\Entities\Todo;
use App\Repositories\TodoRepository;

#[ControllerAttribute]
#[RequestMapping('/todos')]
final class TodoController extends Controller
{
    #[GetMapping('')]
    public function index(Request $request, TodoRepository $todos): Response
    {
        $todos->createTable();

        $editId = $request->query('edit');
        $editingTodo = is_numeric($editId) ? $todos->findById((int) $editId) : null;

        return $this->renderList($request, $todos, [
            'editingTodo' => $editingTodo,
            'flash' => $this->resolveFlash($request->query('saved')),
        ]);
    }

    #[PostMapping('')]
    public function store(Request $request, TodoRepository $todos): Response
    {
        $this->verifyCsrf($request);
        $todos->createTable();

        try {
            $validated = $this->validate($request, [
                'title' => 'required|string|min:2|max:140',
                'description' => 'nullable|string|max:500',
                'priority' => 'required|in:low,medium,high',
            ]);
        } catch (ValidationException $e) {
            return $this->renderList($request, $todos, [
                'errors' => $e->errors(),
                'old' => $request->all(),
            ], 422);
        }

        $todo = new Todo();
        $todo->title = trim((string) $validated['title']);
        $desc = isset($validated['description']) ? trim((string) $validated['description']) : '';
        $todo->description = $desc !== '' ? $desc : null;
        $todo->priority = (string) $validated['priority'];
        $todo->completed = false;

        $todos->save($todo);

        return $this->redirect('/todos?saved=created');
    }

    #[PostMapping('/{id}/update')]
    public function update(int $id, Request $request, TodoRepository $todos): Response
    {
        $this->verifyCsrf($request);
        $todos->createTable();
        $todo = $todos->findById($id);

        if ($todo === null) {
            return $this->redirect('/todos?saved=not_found');
        }

        try {
            $validated = $this->validate($request, [
                'title' => 'required|string|min:2|max:140',
                'description' => 'nullable|string|max:500',
                'priority' => 'required|in:low,medium,high',
                'completed' => 'nullable|bool',
            ]);
        } catch (ValidationException $e) {
            return $this->renderList($request, $todos, [
                'editingTodo' => $todo,
                'errors' => $e->errors(),
                'old' => $request->all(),
            ], 422);
        }

        $todo->title = trim((string) $validated['title']);
        $desc = isset($validated['description']) ? trim((string) $validated['description']) : '';
        $todo->description = $desc !== '' ? $desc : null;
        $todo->priority = (string) $validated['priority'];
        $todo->completed = array_key_exists('completed', $validated)
            ? filter_var($validated['completed'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $todos->save($todo);

        return $this->redirect('/todos?saved=updated');
    }

    #[PostMapping('/{id}/toggle')]
    public function toggle(int $id, Request $request, TodoRepository $todos): Response
    {
        $this->verifyCsrf($request);
        $todos->createTable();
        $todo = $todos->findById($id);

        if ($todo !== null) {
            $todo->completed = !$todo->completed;
            $todos->save($todo);
        }

        return $this->redirect('/todos?saved=toggled');
    }

    #[PostMapping('/{id}/delete')]
    public function destroy(int $id, Request $request, TodoRepository $todos): Response
    {
        $this->verifyCsrf($request);
        $todos->createTable();
        $todos->deleteById($id);

        return $this->redirect('/todos?saved=deleted');
    }

    #[PostMapping('/clear-completed')]
    public function clearCompleted(Request $request, TodoRepository $todos): Response
    {
        $this->verifyCsrf($request);
        $todos->createTable();
        $todos->deleteByCompleted(true);

        return $this->redirect('/todos?saved=cleared');
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function renderList(
        Request $request,
        TodoRepository $todos,
        array $extra = [],
        int $statusCode = 200
    ): Response {
        $statusFilter = (string) ($request->query('status', 'all'));
        $priorityFilter = (string) ($request->query('priority', ''));
        $search = trim((string) ($request->query('q', '')));

        $query = $todos->query();

        if ($statusFilter === 'pending') {
            $query->where('completed', false);
        } elseif ($statusFilter === 'completed') {
            $query->where('completed', true);
        }

        if (in_array($priorityFilter, ['low', 'medium', 'high'], true)) {
            $query->where('priority', $priorityFilter);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $pattern = '%' . $search . '%';
                $q->whereLike('title', $pattern)->orWhereLike('description', $pattern);
            });
        }

        $items = $query->orderBy('completed', 'asc')->orderByDesc('id')->get();
        $summary = $todos->summarizeCounts();

        return $this->view('pages/todos', array_merge([
            'title' => 'Todo List - PHP Micro Framework',
            'items' => $items,
            'summary' => $summary,
            'statusFilter' => $statusFilter,
            'priorityFilter' => $priorityFilter,
            'search' => $search,
            'editingTodo' => null,
            'flash' => null,
        ], $extra), $statusCode);
    }

    private function resolveFlash(mixed $saved): ?string
    {
        return match ($saved) {
            'created' => 'Todo added to SQLite.',
            'updated' => 'Todo updated.',
            'toggled' => 'Todo status updated.',
            'deleted' => 'Todo deleted.',
            'cleared' => 'Completed todos cleared.',
            'not_found' => 'Todo not found.',
            default => null,
        };
    }
}
