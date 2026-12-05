<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Lang;
use App\Models\Dataset;
use App\Models\Project;
use App\Models\Sharing;

final class HomeController extends Controller
{
    public function index(): void
    {
        $userId = (int) Auth::id();
        $datasets = new Dataset();
        $cards = [];
        if (Auth::hasPermission('folders.manage')) {
            $cards[] = ['label' => Lang::get('folders.title'), 'count' => $datasets->countOf($userId), 'url' => '/folders'];
        }
        if (Auth::hasPermission('projects.manage')) {
            $cards[] = ['label' => Lang::get('projects.title'), 'count' => count((new Project())->allOf($userId)), 'url' => '/projects'];
        }
        if (Auth::hasPermission('datasets.view_shared')) {
            $cards[] = ['label' => Lang::get('sharing.with_me'), 'count' => count((new Sharing())->with($userId)), 'url' => '/shared'];
        }
        $this->render('home/dashboard', [
            'title' => Lang::get('home.title'),
            'cards' => $cards,
            'canManage' => Auth::hasPermission('datasets.manage'),
            'recent' => Auth::hasPermission('datasets.manage') ? $datasets->recentOf($userId) : [],
        ]);
    }
}
