<?php

declare(strict_types=1);

namespace App\Modules\Authentication\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Services\Authentication\AuthenticationService;

/**
 * Login / logout / registration / password reset.
 */
final class AuthController extends Controller
{
    public function __construct(private readonly AuthenticationService $auth = new AuthenticationService())
    {
    }

    public function showLogin(Request $request): Response
    {
        if (Auth::check() && !\App\Core\Portal::isKioskSession()) {
            return $this->redirect(Url::homeForUser());
        }
        return $this->view('auth.login', ['title' => 'Sign in'], 'layouts.auth');
    }

    public function login(Request $request): Response
    {
        $data = $this->validate($request, [
            'email' => 'required|email|max:190',
            'password' => 'required|max:200',
        ], ['email' => 'Email address', 'password' => 'Password']);

        $user = $this->auth->attemptLogin($data['email'], $data['password'], $request->ip(), $request->userAgent());

        $membership = $this->auth->resolveMembership($user);
        $portal = null;
        if ($membership !== null) {
            // Employee-only memberships go straight to the self-service portal.
            $roles = array_column(Database::select(
                'SELECT r.slug FROM roles r JOIN membership_roles mr ON mr.role_id = r.id WHERE mr.membership_id = ?',
                [$membership['id']]
            ), 'slug');
            $portal = ($roles === ['employee']) ? 'employee' : 'organization';
            Auth::login($user, (int)$membership['id'], $portal);
        } else {
            Auth::login($user);
        }

        $intended = Session::get('_intended');
        Session::forget('_intended');

        if ($request->wantsJson()) {
            return $this->apiSuccess('Signed in successfully.', ['redirect' => $intended ?: url(Url::homeForUser())]);
        }
        return Response::redirect($intended ?: url(Url::homeForUser()));
    }

    public function logout(Request $request): Response
    {
        Audit::record('user_logout', 'authentication', 'user', Auth::id());
        Auth::logout();
        return $this->redirect('/login');
    }

    // ------------------------------------------------------------------
    // Organization registration
    // ------------------------------------------------------------------

    public function showRegister(Request $request): Response
    {
        return $this->view('auth.register', ['title' => 'Register your organization'], 'layouts.auth');
    }

    public function register(Request $request): Response
    {
        $data = $this->validate($request, [
            'organization_name' => 'required|max:190',
            'business_info' => 'max:255',
            'contact_email' => 'required|email|max:190',
            'contact_phone' => 'max:50',
            'address' => 'max:255',
            'city' => 'max:120',
            'country' => 'max:100',
            'timezone' => 'max:64',
            'currency' => 'max:8',
            'owner_name' => 'required|max:190',
            'email' => 'required|email|max:190',
            'password' => 'required|min:8|max:200',
            'password_confirmation' => 'required',
        ], [
            'organization_name' => 'Organization name', 'contact_email' => 'Organization contact email',
            'owner_name' => 'Owner name', 'email' => 'Email address', 'password' => 'Password',
        ]);

        if (!preg_match('/[A-Za-z]/', $data['password']) || !preg_match('/\d/', $data['password'])) {
            throw new BusinessRuleException('Password must contain at least one letter and one number.');
        }

        $result = $this->auth->registerOrganization($data);

        Session::flash('success', 'Your organization has been registered and is awaiting platform approval. You will be able to sign in once it is activated.');
        return $this->redirect('/login');
    }

    // ------------------------------------------------------------------
    // Password reset
    // ------------------------------------------------------------------

    public function showForgot(Request $request): Response
    {
        return $this->view('auth.forgot', ['title' => 'Forgot password'], 'layouts.auth');
    }

    public function sendResetLink(Request $request): Response
    {
        $data = $this->validate($request, ['email' => 'required|email|max:190'], ['email' => 'Email address']);
        try {
            $this->auth->requestPasswordReset($data['email'], $request->ip());
        } catch (\Throwable $e) {
            Logger::warning('Password reset request failed', ['error' => $e->getMessage()]);
        }
        Session::flash('success', 'If an account exists for that email, a password reset link has been queued. Check your inbox (and the mail queue if SMTP is not configured).');
        return $this->redirect('/forgot-password');
    }

    public function showReset(Request $request): Response
    {
        return $this->view('auth.reset', [
            'title' => 'Reset password',
            'token' => (string)$request->input('token', ''),
            'email' => (string)$request->input('email', ''),
        ], 'layouts.auth');
    }

    public function reset(Request $request): Response
    {
        $data = $this->validate($request, [
            'email' => 'required|email|max:190',
            'token' => 'required|max:128',
            'password' => 'required|min:8|max:200',
            'password_confirmation' => 'required',
        ], ['email' => 'Email address', 'password' => 'Password']);

        if (!preg_match('/[A-Za-z]/', $data['password']) || !preg_match('/\d/', $data['password'])) {
            throw new BusinessRuleException('Password must contain at least one letter and one number.');
        }

        $this->auth->resetPassword($data['email'], $data['token'], $data['password']);
        Session::flash('success', 'Your password has been reset. You can now sign in with your new password.');
        return $this->redirect('/login');
    }

    /** Screen shown when the account has no usable organization. */
    public function noOrganization(Request $request): Response
    {
        $user = Auth::user();
        $memberships = Database::select(
            'SELECT m.status AS membership_status, o.name, o.status AS org_status
             FROM organization_memberships m
             JOIN organizations o ON o.id = m.organization_id
             WHERE m.user_id = ? AND o.deleted_at IS NULL',
            [Auth::id()]
        );
        return $this->view('auth.no-organization', ['title' => 'Organization pending', 'memberships' => $memberships], 'layouts.auth');
    }
}
