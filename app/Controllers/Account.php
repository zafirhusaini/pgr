<?php

namespace App\Controllers;

class Account extends Site
{
    public const PROFILE_RULES = [
        'fullname'=>'required|string|min_length[2]|max_length[100]',
        'email'=>'required|string|valid_email|max_length[191]',
        'phone'=>'required|string|regex_match[/^(?=(?:\D*\d){7})[+0-9 ()-]{7,20}$/]',
        'emergency'=>'required|string|regex_match[/^(?=(?:\D*\d){7})[+0-9 ()-]{7,20}$/]',
    ];
    public const PASSWORD_RULES = [
        'password'=>'required|string|min_length[8]|max_length[72]',
        'confirm'=>'required|string|matches[password]',
    ];

    public function form($mode)
    {
        return $this->page(ucfirst($mode), $mode);
    }
    public function register()
    {
        $rules = self::PROFILE_RULES + self::PASSWORD_RULES;
        if (!$this->validateData($this->request->getPost(), $rules)) {
            return $this->invalid('/register');
        }
        $p = $this->request->getPost();
        if (mb_strlen(trim($this->request->getPost('fullname'))) < 2) {
            return $this->done('/register', 'Enter a name of at least two characters.');
        }
        if (strlen($p['password']) > 72 || str_contains($p['password'], "\0")) {
            return $this->done('/register', 'Use a password of at most 72 bytes without null characters.');
        }
        $email = strtolower(trim($p['email']));
        if (str_ends_with($email, '@adminpeakgear.com')) {
            return $this->done('/register', 'This domain is reserved for management.');
        }
        $users = model(\App\Models\UserModel::class);
        if ($users->byEmail($email)) {
            return $this->done('/register', 'This email is already registered.');
        }
        try {
            $users->insert(['name' => trim($p['fullname']),'email' => $email,'phone' => $p['phone'],'emergency_contact' => $p['emergency'],'password' => password_hash($p['password'], PASSWORD_DEFAULT),'role' => 'hiker']);
        } catch (\Throwable $e) {
            return $this->done('/register', 'Registration failed. Check the details and try again.');
        }
        return $this->done('/login', 'Account created. Sign in to continue.');
    }
    public function login()
    {
        if (!$this->validateData($this->request->getPost(), ['email' => 'required|valid_email','password' => 'required|string'])) {
            return $this->invalid('/login');
        }
        $key = 'login_' . hash('sha256', $this->request->getIPAddress());
        if (!service('throttler')->check($key, 10, 60)) {
            return $this->done('/login', 'Too many sign-in attempts. Please wait a minute.');
        }
        $user = model(\App\Models\UserModel::class)->byEmail($this->request->getPost('email'));
        if (!$user || !password_verify($this->request->getPost('password'), $user['password'])) {
            return $this->done('/login', 'Email or password is incorrect.');
        }
        if (session('uid') != $user['id']) {
            session()->remove(['cart','quote']);
        }
        session()->regenerate(true);
        session()->set(['authVersion' => hash('sha256', $user['password']), 'uid' => $user['id'],'role' => $user['role'],'name' => $user['name']]);
        $next = session('pending_item');
        $quantity = max(1, (int) session('pending_quantity'));
        session()->remove(['pending_item','pending_quantity']);
        return redirect()->to(base_url($user['role'] === 'admin' ? 'management' : ($next ? 'equipment/'.(int)$next.'?quantity='.$quantity : 'dashboard')));
    }
    public function logout()
    {
        session()->destroy();
        return redirect()->to(base_url());
    }
}
