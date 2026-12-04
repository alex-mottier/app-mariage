<?php

declare(strict_types=1);

use App\Http\Controllers\GuestHomeController;
use Illuminate\Support\Facades\Route;

/*
 * Sites invités : chargé sous `{slug}.<hosts.guest_domain>` (ADR 003). Aucune route du back-office n'y est
 * servie. Le middleware `wedding.guest` (bootstrap/app.php) fixe le mariage courant d'après le sous-domaine, avant
 * la route : un slug sans mariage répond 404. Page rendue par l'entrée Vite invité (resources/js/guest.tsx), la
 * coquille de la tâche 12. Un mariage non publié répond 404 comme un slug inconnu. Aucune route ne change d'état en GET
 * (S1).
 */

Route::get('/', GuestHomeController::class)->name('guest.home');
