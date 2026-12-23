<?php

namespace App\Controllers;

class Home extends BaseController
{
    public function index()
    {
        $session = session();
        if ($session->get('logged_in')) {
            return redirect()->to(base_url(\App\Libraries\RolePolicy::homePath((string) $session->get('role'))));
        }
        if ($session->get('is_queued')) {
            return redirect()->to(base_url('queue'));
        }

        return redirect()->to(base_url('login'));
    }
}
