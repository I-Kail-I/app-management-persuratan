<?php

namespace Config;

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('health', 'Home::health');
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->post('logout', 'Auth::logout', ['filter' => 'auth']);
$routes->get('public', 'PublicSite::home');
$routes->get('public/surat-masuk', 'PublicSite::incoming');
$routes->get('public/surat-keluar', 'PublicSite::outgoing');
$routes->get('public/disposisi', 'PublicSite::dispositions');
$routes->get('public/surat/(:segment)', 'PublicSite::letter/$1');
$routes->get('public/disposisi/(:segment)', 'PublicSite::disposition/$1');
$routes->get('public/kontak', 'PublicSite::contact');
$routes->get('public/logo', 'PublicSite::logo');
$routes->get('/', 'Home::index', ['filter' => 'auth']);
$routes->get('dashboard', 'Home::page/dashboard', ['filter' => 'auth']);
$routes->get('incoming', 'Home::page/incoming', ['filter' => 'auth']);
$routes->get('outgoing', 'Home::page/outgoing', ['filter' => 'auth']);
$routes->get('dispositions', 'Home::page/dispositions', ['filter' => 'auth']);
$routes->get('reports', 'Home::page/reports', ['filter' => 'auth']);
$routes->get('references', 'Home::page/references', ['filter' => 'auth']);
$routes->get('settings', 'Home::page/settings', ['filter' => 'auth']);
$routes->get('users', 'Home::page/users', ['filter' => 'auth']);

$routes->group('api', ['filter' => 'auth'], static function ($routes): void {
    $routes->get('state', 'CorrespondenceApi::state');
    $routes->get('csrf', 'CorrespondenceApi::csrf');
    $routes->post('work-year', 'CorrespondenceApi::setWorkYear');
    $routes->put('account/password', 'Auth::changePassword');
    $routes->post('incoming', 'CorrespondenceApi::createIncoming');
    $routes->put('incoming/(:segment)', 'CorrespondenceApi::updateIncoming/$1');
    $routes->delete('incoming/(:segment)', 'CorrespondenceApi::deleteIncoming/$1');
    $routes->post('outgoing', 'CorrespondenceApi::createOutgoing');
    $routes->get('outgoing/next-number', 'CorrespondenceApi::nextOutgoingNumber');
    $routes->post('outgoing/attachment', 'CorrespondenceApi::uploadOutgoingAttachment');
    $routes->get('outgoing/(:segment)/attachment', 'CorrespondenceApi::downloadOutgoingAttachment/$1');
    $routes->put('outgoing/(:segment)', 'CorrespondenceApi::updateOutgoing/$1');
    $routes->delete('outgoing/(:segment)', 'CorrespondenceApi::deleteOutgoing/$1');
    $routes->post('dispositions', 'CorrespondenceApi::createDisposition');
    $routes->put('dispositions/(:segment)', 'CorrespondenceApi::updateDisposition/$1');
    $routes->post('dispositions/(:segment)/approval', 'CorrespondenceApi::decideApproval/$1');
    $routes->put('settings/approval-workflow', 'CorrespondenceApi::updateApprovalWorkflow');
    $routes->get('notifications', 'CorrespondenceApi::notifications');
    $routes->post('letters/import', 'CorrespondenceApi::importLetters');
    $routes->get('audit', 'CorrespondenceApi::audit');
    $routes->post('references', 'CorrespondenceApi::createReference');
    $routes->put('references', 'CorrespondenceApi::updateReference');
    $routes->delete('references', 'CorrespondenceApi::deleteReference');
    $routes->get('settings', 'AdminApi::settings');
    $routes->put('settings', 'AdminApi::updateSettings');
    $routes->post('settings/logo', 'AdminApi::uploadLogo');
    $routes->delete('settings/logo', 'AdminApi::deleteLogo');
    $routes->get('users', 'AdminApi::users');
    $routes->post('users', 'AdminApi::createUser');
    $routes->put('users/(:num)', 'AdminApi::updateUser/$1');
});

$routes->get('admin/backup.sql', 'DatabaseBackup::download', ['filter' => 'auth']);
$routes->get('admin/backup.zip', 'CorrespondenceApi::exportBackup', ['filter' => 'auth']);
