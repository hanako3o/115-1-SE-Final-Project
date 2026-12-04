<?php

namespace App\Controllers;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Controllers\RegisterController;
use CodeIgniter\Shield\Exceptions\ValidationException;

class Registration extends RegisterController
{
    public function registerAction(): RedirectResponse
    {
        if (auth()->loggedIn() || ! setting('Auth.allowRegistration')) {
            return redirect()->to('/');
        }

        $data = $this->request->getPost(['username', 'email', 'password', 'password_confirm']);
        if (! $this->validateData($data, $this->getValidationRules(), [], config('Auth')->DBGroup)) {
            return redirect()->route('register')->with('errors', $this->validator->getErrors());
        }

        unset($data['password_confirm']);
        $users = $this->getUserProvider();
        $account = $users->createNewUser($data);
        $account->status = 'pending';
        $db = db_connect(config('Auth')->DBGroup);
        $db->transException(true)->transBegin();
        try {
            $users->save($account);
            $account = $users->findById($users->getInsertID());
            $users->addToDefaultGroup($account);
            $db->transCommit();
        } catch (ValidationException $e) {
            $db->transRollback();
            return redirect()->route('register')->with('errors', $users->errors());
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        Events::trigger('register', $account);
        return redirect()->route('login')->with('message', '已送出一般會員申請，請於核准後登入。');
    }
}
