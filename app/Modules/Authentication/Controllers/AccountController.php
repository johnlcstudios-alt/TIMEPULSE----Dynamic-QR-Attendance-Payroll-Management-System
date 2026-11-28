<?php

declare(strict_types=1);

namespace App\Modules\Authentication\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\Authentication\AuthenticationService;
use App\Services\NotificationService;

/**
 * Account self-management: profile, password, active sessions.
 */
final class AccountController extends Controller
{
    public function __construct(private readonly AuthenticationService $auth = new AuthenticationService())
    {
    }

    public function profile(Request $request): Response
    {
        $user = Auth::user();
        $sessions = Database::select(
            'SELECT * FROM user_sessions WHERE user_id = ? AND revoked_at IS NULL ORDER BY last_activity_at DESC LIMIT 20',
            [Auth::id()]
        );
        return $this->view('shared.account.profile', [
            'title' => 'My Account',
            'profile' => $user,
            'sessions' => $sessions,
            'currentSessionHash' => hash('sha256', \App\Core\Session::id()),
        ]);
    }

    public function updateProfile(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|max:190',
            'phone' => 'max:50',
        ], ['name' => 'Display name']);

        Database::update('users', [
            'name' => $data['name'],
            'phone' => $data['phone'] ?: null,
        ], 'id = ?', [Auth::id()]);

        Audit::crud('update', 'account', 'user', Auth::id(), ['name' => $data['name']]);
        return $this->withSuccess('Profile updated.', '/account');
    }

    public function changePassword(Request $request): Response
    {
        $data = $this->validate($request, [
            'current_password' => 'required|max:200',
            'password' => 'required|min:8|max:200',
            'password_confirmation' => 'required',
        ], ['current_password' => 'Current password', 'password' => 'New password']);

        if (!preg_match('/[A-Za-z]/', $data['password']) || !preg_match('/\d/', $data['password'])) {
            \App\Core\Session::flash('error', 'Password must contain at least one letter and one number.');
            return $this->back();
        }

        $this->auth->changePassword(Auth::user(), $data['current_password'], $data['password']);
        return $this->withSuccess('Password changed successfully.', '/account');
    }

    public function revokeSession(Request $request): Response
    {
        $sessionId = (int)$request->input('session_id', 0);
        $record = Database::selectOne(
            'SELECT * FROM user_sessions WHERE id = ? AND user_id = ? AND revoked_at IS NULL',
            [$sessionId, Auth::id()]
        );
        if ($record === null) {
            return $this->withError('Session not found.', '/account');
        }
        $isCurrent = hash('sha256', \App\Core\Session::id()) === $record['session_id_hash'];
        Database::update('user_sessions', ['revoked_at' => now_utc()], 'id = ?', [$record['id']]);
        Audit::record('session_revoked', 'account', 'user_session', $record['id']);
        if ($isCurrent) {
            Auth::logout();
            return $this->redirect('/login');
        }
        return $this->withSuccess('Session revoked.', '/account');
    }

    public function notifications(Request $request): Response
    {
        $notifications = NotificationService::latestFor(Auth::id(), 50);
        $unread = NotificationService::unreadCount(Auth::id());
        if ($request->wantsJson()) {
            $html = \App\Core\View::render('shared.account._notification-list', ['notifications' => $notifications]);
            return $this->apiSuccess('', ['html' => $html, 'unread' => $unread]);
        }
        return $this->view('shared.account.notifications', [
            'title' => 'Notifications',
            'notifications' => $notifications,
            'unread' => $unread,
        ]);
    }

    public function markNotificationsRead(Request $request): Response
    {
        NotificationService::markRead(Auth::id());
        if ($request->wantsJson()) {
            return $this->apiSuccess('All notifications marked as read.');
        }
        return $this->withSuccess('All notifications marked as read.', '/notifications');
    }
}
