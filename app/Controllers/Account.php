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
    public static function malaysiaPhone(string $value): ?string
    {
        $number = preg_replace('/[ ()-]/', '', trim($value));
        if (str_starts_with($number, '+60')) $number = substr($number, 3);
        elseif (str_starts_with($number, '0')) $number = substr($number, 1);
        if (!preg_match('/^(?:11[0-9]{8}|1[02-9][0-9]{7}|3[0-9]{8}|[4-79][0-9]{7}|8[0-9]{7})$/D', $number)) return null;
        return '+60'.$number;
    }

    public const PASSWORD_RULES = [
        'password'=>'required|string|min_length[8]|max_length[72]',
        'confirm'=>'required|string|matches[password]',
    ];

    public function form($mode)
    {
        $item = $this->request->getGet('item');
        if ($mode === 'login' && is_string($item) && ctype_digit($item)) {
            session()->set('pending_item', (int) $item);
            $quantity = filter_var($this->request->getGet('quantity'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999999]]);
            session()->set('pending_quantity', $quantity ?: 1);

        }
        return $this->page(ucfirst($mode), $mode);
    }
    private function registrationErrors(array $errors)
    {
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode(422)->setJSON([
                'errors' => $errors, 'csrfName' => csrf_token(), 'csrfHash' => csrf_hash(),
            ]);
        }

        $values = array_filter($this->request->getPost(['fullname', 'email', 'phone', 'emergency']), 'is_string');
        return $this->page('Register', 'register', compact('errors', 'values'));
    }

    public function register()
    {
        if (!service('throttler')->check('register_'.hash('sha256',$this->request->getIPAddress()), 10, 300)) {
            return $this->registrationErrors(['form'=>'Too many registration attempts. Please try again later.']);
        }
        $rules = self::PROFILE_RULES + self::PASSWORD_RULES;
        if (!$this->validateData($this->request->getPost(), $rules)) {
            return $this->registrationErrors($this->validator->getErrors());
        }
        $p = $this->request->getPost();
        if (mb_strlen(trim($this->request->getPost('fullname'))) < 2) {
            return $this->registrationErrors(['fullname' => 'Enter a name of at least two characters.']);
        }
        if (strlen($p['password']) > 72 || str_contains($p['password'], "\0")) {
            return $this->registrationErrors(['password'=>'Use at most 72 bytes without null characters.']);
        }
        foreach (['phone', 'emergency'] as $field) {
            $p[$field] = self::malaysiaPhone($p[$field]);
            if ($p[$field] === null) return $this->registrationErrors([$field => 'Enter a valid Malaysian phone number, e.g. +60 12 345 6789.']);
        }
        $email = strtolower(trim($p['email']));
        if (str_ends_with($email, '@adminpeakgear.com')) {
            return $this->registrationErrors(['email' => 'This domain is reserved for management.']);
        }
        $users = model(\App\Models\UserModel::class);
        if ($users->byEmail($email)) {
            return $this->registrationErrors(['email' => 'This email is already registered.']);
        }
        try {
            $ok = $users->insert(['name' => trim($p['fullname']),'email' => $email,'phone' => $p['phone'],'emergency_contact' => $p['emergency'],'password' => password_hash($p['password'], PASSWORD_DEFAULT),'role' => 'hiker']);
            if (!$ok) return $this->registrationErrors(['form'=>'Unable to save your account.']);
        } catch (\Throwable $e) {
            return $this->registrationErrors(['form' => 'Registration failed. Check the details and try again.']);
        }
        if ($this->request->isAJAX()) {
            session()->setFlashdata('notice', 'Account created. Sign in to continue.');
            return $this->response->setJSON(['redirect' => base_url('login')]);
        }
        return $this->done('/login', 'Account created. Sign in to continue.');
    }
    public function login()
    {
        if (!$this->validateData($this->request->getPost(), ['email' => 'required|valid_email|max_length[191]','password' => 'required|string|max_length[72]'])) {
            return $this->invalid('/login');
        }
        $key = 'login_' . hash('sha256', $this->request->getIPAddress());
        if (!service('throttler')->check($key, 10, 60)) {
            return $this->done('/login', 'Too many sign-in attempts. Please wait a minute.');
        }
        $user = model(\App\Models\UserModel::class)->byEmail($this->request->getPost('email'));
        if (!$user || strlen($this->request->getPost('password')) > 72 || !password_verify($this->request->getPost('password'), $user['password'])) {
            return $this->fieldError('/login', 'email', 'Email or password is incorrect.');
        }
        if (session('uid') != $user['id']) {
            session()->remove(['cart','quote']);
        }
        session()->regenerate(true);
        session()->set(['authVersion' => hash('sha256', $user['password']), 'uid' => $user['id'],'role' => $user['role'],'name' => $user['name']]);
        $next = session('pending_item');
        $destination = session('after_login');
        session()->remove('after_login');
        if ($user['role'] === 'hiker' && is_string($destination)
            && preg_match('~^(?:dashboard|profile|password|cart|payments(?:/[0-9]+(?:/(?:return|receipt))?)?|bookings(?:/[0-9]+(?:/(?:receipt|confirmed|pdf|pay))?)?)$~D', $destination)) {
            session()->remove(['pending_item','pending_quantity']);
            return redirect()->to(base_url($destination));
        }
        $quantity = max(1, (int) session('pending_quantity'));
        session()->remove(['pending_item','pending_quantity']);
        return redirect()->to(base_url($user['role'] === 'admin' ? 'management' : ($next ? 'equipment/'.(int)$next.'?quantity='.$quantity : '')));
    }
    public function logout()
    {
        session()->destroy();
        return redirect()->to(base_url());
    }
}
