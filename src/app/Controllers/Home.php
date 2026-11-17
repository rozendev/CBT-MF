<?php

namespace App\Controllers;

class Home extends BaseController
{
    public function index()
    {
        if (session()->get('logged_in')) {
            return redirect()->to(base_url(\App\Libraries\RolePolicy::homePath((string) session()->get('role'))));
        }

        return redirect()->to(base_url('login'));
    }
}
