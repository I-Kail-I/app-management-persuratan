<?php

namespace App\Controllers;

use App\Libraries\Organization;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class Auth extends BaseController
{
    public function login(): RedirectResponse|string
    {
        if (session()->has('auth_user')) {
            return redirect()->to(site_url('dashboard'));
        }

        helper('form');

        return view('auth/login', [
            'error'        => session()->getFlashdata('auth_error'),
            'workYears'    => $this->workYears(),
            'organization' => (new Organization())->brand(),
        ]);
    }

    public function attempt(): RedirectResponse
    {
        $rawUsername = $this->request->getPost('username');
        $rawPassword = $this->request->getPost('password');
        $username = is_string($rawUsername) ? trim($rawUsername) : '';
        $password = is_string($rawPassword) ? $rawPassword : '';
        $workYear = filter_var($this->request->getPost('work_year'), FILTER_VALIDATE_INT);
        $availableYears = $this->workYears();
        if ($workYear === false || ! in_array($workYear, $availableYears, true)) {
            session()->setFlashdata('auth_error', 'Pilih tahun kerja yang tersedia.');
            return redirect()->to(site_url('login'))->withInput();
        }

        $clientIp = $this->request->getIPAddress();
        $throttler = service('throttler');
        $ipRateLimitKey = hash('sha256', $clientIp);
        $userRateLimitKey = hash('sha256', strtolower($username) . "\0" . $clientIp);
        if (! $throttler->check($ipRateLimitKey, 120, 900)
            || ! $throttler->check($userRateLimitKey, 5, 900)) {
            session()->setFlashdata('auth_error', 'Percobaan masuk terlalu sering. Coba lagi nanti.');

            return redirect()->to(site_url('login'))->withInput();
        }

        $user = (new UserModel())->where('username', $username)->first();
        if (! $user || ! (bool) $user['is_active'] || ! password_verify($password, $user['password_hash'])) {
            session()->setFlashdata('auth_error', 'Username atau kata sandi tidak valid.');

            return redirect()->to(site_url('login'))->withInput();
        }

        session()->regenerate(true);
        session()->set('auth_user', [
            'id'        => (int) $user['id'],
            'username'  => $user['username'],
            'full_name' => $user['full_name'],
            'role'      => $user['role'],
        ]);
        session()->set('work_year', $workYear);
        (new UserModel())->update($user['id'], ['last_login_at' => date('Y-m-d H:i:s')]);

        return redirect()->to(site_url('dashboard'));
    }

    public function logout(): RedirectResponse
    {
        session()->destroy();

        return redirect()->to(site_url('login'));
    }

    public function changePassword(): \CodeIgniter\HTTP\ResponseInterface
    {
        $input = $this->request->getJSON(true) ?? [];
        $currentPassword = $input['current_password'] ?? null;
        $newPassword = $input['new_password'] ?? null;
        $confirmation = $input['password_confirmation'] ?? null;
        if (! is_string($currentPassword) || ! is_string($newPassword) || ! is_string($confirmation)
            || strlen($newPassword) < 14 || strlen($newPassword) > 72 || $newPassword !== $confirmation) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Kata sandi baru harus sama dengan konfirmasi dan terdiri dari 14–72 byte.']);
        }

        $identity = session()->get('auth_user') ?? [];
        $users = new UserModel();
        $user = $users->find((int) ($identity['id'] ?? 0));
        if (! $user || ! password_verify($currentPassword, $user['password_hash'])) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Kata sandi saat ini tidak valid.']);
        }

        $users->update($user['id'], ['password_hash' => password_hash($newPassword, PASSWORD_DEFAULT)]);

        return $this->response->setJSON(['updated' => true]);
    }

    /** @return list<int> */
    private function workYears(): array
    {
        $db = db_connect();
        $years = [(int) date('Y')];
        foreach (['incoming_letters' => 'work_year', 'outgoing_letters' => 'work_year'] as $table => $column) {
            try {
                foreach ($db->table($table)->select($column)->distinct()->get()->getResultArray() as $row) {
                    $years[] = (int) $row[$column];
                }
            } catch (\Throwable) {
                // The first login can occur before correspondence tables are migrated.
            }
        }

        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }
}
