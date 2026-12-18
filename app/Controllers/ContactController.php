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

#[ControllerAttribute]
#[RequestMapping('/contact')]
final class ContactController extends Controller
{
    #[GetMapping('')]
    public function showForm(): Response
    {
        return $this->view('pages/contact', [
            'title' => 'Contact - PHP Micro Framework',
        ]);
    }

    #[PostMapping('')]
    public function submitForm(Request $request): Response
    {
        $this->verifyCsrf($request);

        try {
            $validated = $this->validate($request, [
                'name' => 'required|string|min:2|max:80',
                'email' => 'nullable|email',
                'message' => 'required|string|min:3|max:500',
            ]);
        } catch (ValidationException $e) {
            return $this->view('pages/contact', [
                'title' => 'Contact - PHP Micro Framework',
                'errors' => $e->errors(),
                'old' => $request->all(),
            ], 422);
        }

        return $this->view('pages/contact', [
            'title' => 'Contact - PHP Micro Framework',
            'submittedName' => trim((string) $validated['name']),
            'submittedEmail' => $validated['email'] ?? null,
            'submittedMessage' => trim((string) $validated['message']),
        ]);
    }
}
