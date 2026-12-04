<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;

class Accounts extends BaseController
{
    public function index(): string
    {
        return view('accounts', [
            'accounts' => auth()->getProvider()->withGroups()->findAll(),
            'roles' => config('AuthGroups')->groups,
        ]);
    }

    public function update(int $id)
    {
        $users = auth()->getProvider();
        $account = $users->findById($id);
        if ($account === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $status = $this->request->getPost('status');
        $role = $this->request->getPost('role');
        if ($id === (int) auth()->id() || ! in_array($status, ['approved', 'rejected'], true)
            || ! is_string($role) || ! array_key_exists($role, config('AuthGroups')->groups)) {
            return $this->response->setStatusCode(400)->setBody('帳號、審核決定或角色無效。');
        }

        $users->review($account, $status, $role);
        return redirect()->to('admin/accounts')->with('message', '已更新帳號。');
    }
}
