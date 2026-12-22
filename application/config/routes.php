<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| URI ROUTING
| -------------------------------------------------------------------------
| This file lets you re-map URI requests to specific controller functions.
|
| Typically there is a one-to-one relationship between a URL string
| and its corresponding controller class/method. The segments in a
| URL normally follow this pattern:
|
|	example.com/class/method/id/
|
| In some instances, however, you may want to remap this relationship
| so that a different class/function is called than the one
| corresponding to the URL.
|
| Please see the user guide for complete details:
|
|	https://codeigniter.com/userguide3/general/routing.html
|
| -------------------------------------------------------------------------
| RESERVED ROUTES
| -------------------------------------------------------------------------
|
| There are three reserved routes:
|
|	$route['default_controller'] = 'welcome';
|
| This route indicates which controller class should be loaded if the
| URI contains no data. In the above example, the "welcome" class
| would be loaded.
|
|	$route['404_override'] = 'errors/page_missing';
|
| This route will tell the Router which controller/method to use if those
| provided in the URL cannot be matched to a valid route.
|
|	$route['translate_uri_dashes'] = FALSE;
|
| This is not exactly a route, but allows you to automatically route
| controller and method names that contain dashes. '-' isn't a valid
| class or method name character, so it requires translation.
| When you set this option to TRUE, it will replace ALL dashes in the
| controller and method URI segments.
|
| Examples:	my-controller/index	-> my_controller/index
|		my-controller/my-method	-> my_controller/my_method
*/
$route['default_controller'] = 'welcome';
$route['404_override'] = '';
$route['translate_uri_dashes'] = FALSE;

/*
| -------------------------------------------------------------------------
| API ROUTES (WhatsApp-like Chat Backend)
| -------------------------------------------------------------------------
*/
$route['api/install']              = 'api/install';
$route['api/register']             = 'api/register';
$route['api/login']                = 'api/login';
$route['api/logout']               = 'api/logout';
$route['api/change_password']      = 'api/change_password';
$route['api/forgot_password']      = 'api/forgot_password';
$route['api/fcm_status']           = 'api/fcm_status';
$route['api/upload_service_account'] = 'api/upload_service_account';
$route['api/profile']              = 'api/profile';
$route['api/update_profile']       = 'api/update_profile';
$route['api/update_profile_image'] = 'api/update_profile_image';
$route['api/save_token']           = 'api/save_token';
$route['api/check_device_token']   = 'api/check_device_token';
$route['api/users']                = 'api/users';
$route['api/conversations']        = 'api/conversations';
$route['api/messages']             = 'api/messages';
$route['api/send_message']         = 'api/send_message';
$route['api/send_media']           = 'api/send_media';
$route['api/edit_message']         = 'api/edit_message';
$route['api/delete_message']       = 'api/delete_message';
$route['api/mark_read']            = 'api/mark_read';
$route['api/archive_chat']         = 'api/archive_chat';
$route['api/block_user']           = 'api/block_user';
$route['api/unfriend']             = 'api/unfriend';
$route['api/mute_chat']            = 'api/mute_chat';
$route['api/clear_chat']           = 'api/clear_chat';
$route['api/typing']               = 'api/typing';
$route['api/heartbeat']            = 'api/heartbeat';
$route['api/user_status']          = 'api/user_status';

// Group Chat Routes
$route['api/create_group']         = 'api/create_group';
$route['api/groups']               = 'api/groups';
$route['api/group_details']        = 'api/group_details';
$route['api/send_group_message']   = 'api/send_group_message';
$route['api/send_group_media']     = 'api/send_group_media';
$route['api/group_messages']       = 'api/group_messages';
$route['api/add_group_members']    = 'api/add_group_members';
$route['api/approve_group_member'] = 'api/approve_group_member';
$route['api/update_member_role']   = 'api/update_member_role';
$route['api/remove_group_member']  = 'api/remove_group_member';
$route['api/update_group']         = 'api/update_group';
$route['api/delete_group']         = 'api/delete_group';
$route['api/mark_group_read']      = 'api/mark_group_read';

// 1-to-1 WebRTC Calling Routes
$route['api/call_initiate']        = 'api/call_initiate';
$route['api/call_answer']          = 'api/call_answer';
$route['api/call_reject']          = 'api/call_reject';
$route['api/call_end']             = 'api/call_end';
$route['api/call_status']          = 'api/call_status';
$route['api/call_signal']          = 'api/call_signal';
$route['api/call_signals']         = 'api/call_signals';
$route['api/call_logs']            = 'api/call_logs';

// Group WebRTC Calling Routes
$route['api/group_call_start']     = 'api/group_call_start';
$route['api/group_call_join']      = 'api/group_call_join';
$route['api/group_call_leave']     = 'api/group_call_leave';
$route['api/group_call_status']    = 'api/group_call_status';
$route['api/incoming_group_call']  = 'api/incoming_group_call';
$route['api/group_call_signal']    = 'api/group_call_signal';
$route['api/group_call_signals']   = 'api/group_call_signals';
$route['api/report']               = 'api/report';

$route['api/(:any)']               = 'api/$1';

/*
| -------------------------------------------------------------------------
| ADMIN PANEL ROUTES (Live & Local Clean URLs)
| -------------------------------------------------------------------------
*/
$route['admin']                              = 'admin/welcome';
$route['admin/login']                        = 'admin/login';
$route['admin/login/logout']                 = 'admin/login/logout';
$route['admin/logout']                       = 'admin/login/logout';
$route['admin/home']                         = 'admin/home';
$route['admin/home/chart_data']              = 'admin/home/chart_data';
$route['admin/users']                        = 'admin/users';
$route['admin/users/detail/(:num)']          = 'admin/users/detail/$1';
$route['admin/users/toggle_block/(:num)']    = 'admin/users/toggle_block/$1';
$route['admin/users/delete/(:num)']          = 'admin/users/delete/$1';
$route['admin/groups']                       = 'admin/groups';
$route['admin/groups/detail/(:num)']         = 'admin/groups/detail/$1';
$route['admin/groups/delete/(:num)']         = 'admin/groups/delete/$1';
$route['admin/reports']                      = 'admin/reports';
$route['admin/reports/dismiss/(:num)']       = 'admin/reports/dismiss/$1';
$route['admin/reports/block_user/(:num)']    = 'admin/reports/block_user/$1';
$route['admin/announcements']                = 'admin/announcements';
$route['admin/announcements/send']           = 'admin/announcements/send';
$route['admin/call_logs']                    = 'admin/call_logs';
$route['admin/change_password']              = 'admin/change_password';
$route['admin/(:any)']                       = 'admin/$1';
$route['admin/(:any)/(:any)']                = 'admin/$1/$2';
$route['admin/(:any)/(:any)/(:any)']         = 'admin/$1/$2/$3';

