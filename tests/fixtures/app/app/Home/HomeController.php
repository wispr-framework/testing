<?php

declare(strict_types=1);

namespace App\Home;

use Wispr\Csrf\Csrf;
use Wispr\Map\Get;
use Wispr\Map\Post;
use Wispr\Request;
use Wispr\Response;
use Wispr\Session\Session;
use Wispr\Validation\Validator;

/**
 * The page and the action it posts to live together: the CSRF field, the
 * validation failure and the success flash are all exercised by the client.
 */
final class HomeController
{
    #[Get('/')]
    public function index(Session $session, Csrf $csrf): Response
    {
        $flash = $session->get('flash');
        $session->remove('flash');

        $notice = is_string($flash) ? '<p class="flash">' . e($flash) . '</p>' : '';

        return Response::html(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Contact</title></head><body>'
            . '<h1>Contact</h1>'
            . $notice
            . '<form method="post" action="/contact">'
            . $csrf->field()
            . '<label>Email <input name="email" type="email"></label>'
            . '<label>Message <textarea name="message"></textarea></label>'
            . '<button type="submit">Send</button>'
            . '</form></body></html>',
        );
    }

    #[Post('/contact')]
    public function contact(Request $request, Session $session, Validator $validator): Response
    {
        $errors = $validator->validate(
            [
                'email' => $request->post['email'] ?? null,
                'message' => $request->post['message'] ?? null,
            ],
            [
                'email' => ['required', 'email'],
                'message' => ['required', 'min:10'],
            ],
        );

        $session->set('flash', $errors->isEmpty()
            ? 'Thanks — your message was received.'
            : (string) ($errors->first('email') ?? $errors->first('message') ?? 'Check your input.'));

        return Response::redirect('/');
    }

    #[Get('/api/ping')]
    public function ping(): Response
    {
        return Response::json(['status' => 'ok', 'service' => 'wispr-testing']);
    }
}
