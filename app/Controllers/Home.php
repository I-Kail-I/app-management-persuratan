<?php

namespace App\Controllers;

use App\Libraries\Organization;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class Home extends BaseController
{
    private const APP_PAGES = [
        'dashboard',
        'incoming',
        'outgoing',
        'dispositions',
        'reports',
        'references',
        'settings',
        'users',
    ];

    public function index(): RedirectResponse
    {
        return redirect()->to(site_url('dashboard'));
    }

    public function page(string $page): string|RedirectResponse
    {
        if (! in_array($page, self::APP_PAGES, true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $currentUser = session()->get('auth_user');
        if (in_array($page, ['references', 'users', 'settings'], true) && strtolower(trim($currentUser['role'] ?? '')) !== 'admin') {
            return redirect()->to(site_url('dashboard'));
        }

        return view('persuratan', [
            'currentUser'  => $currentUser,
            'currentPage'  => $page,
            'workYear'     => (int) (session()->get('work_year') ?: date('Y')),
            'organization' => (new Organization())->brand(),
        ]);
    }

    public function health()
    {
        try {
            db_connect()->initialize();

            return $this->response->setJSON(['status' => 'ok']);
        } catch (\Throwable $exception) {
            return $this->response->setStatusCode(503)->setJSON(['status' => 'unavailable']);
        }
    }
}
