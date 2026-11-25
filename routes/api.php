<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

//Route::apiResource('/addresses', App\Models\Location\Address\AddressController::class);
//Route::apiResource('/buildings', App\Models\Location\Building\BuildingController::class);
//Route::apiResource('/rooms', App\Models\Location\Room\RoomController::class);
//Route::apiResource('/sites', App\Models\Location\Site\SiteController::class);
Route::apiResource('/depot-orders', App\Http\Controllers\DepotOrder\DepotOrderController::class);
Route::apiResource('/netbox/orders', App\Http\Controllers\Netbox\PLUGINS\CUSTOMOBJECTS\OrdersController::class);
Route::apiResource('/devices/aruba', App\Models\Device\Aruba\ArubaController::class);
Route::apiResource('/devices/cisco/ios', App\Models\Device\Cisco\IOS\CiscoIOSController::class);
Route::apiResource('/devices/cisco/iosxe', App\Models\Device\Cisco\IOSXE\CiscoIOSXEController::class);
Route::apiResource('/devices/cisco/iosxr', App\Models\Device\Cisco\IOSXR\CiscoIOSXRController::class);
Route::apiResource('/devices/cisco/nxos', App\Models\Device\Cisco\NXOS\CiscoNXOSController::class);
Route::apiResource('/devices/cisco', App\Models\Device\Cisco\CiscoController::class);
Route::apiResource('/devices/juniper', App\Models\Device\Juniper\JuniperController::class);
Route::get('/devices/opengear/summary', [App\Models\Device\Opengear\OpengearController::class, 'summary']);
Route::apiResource('/devices/opengear', App\Models\Device\Opengear\OpengearController::class);
Route::apiResource('/devices/ubiquiti', App\Models\Device\Ubiquiti\UbiquitiController::class);
Route::apiResource('/devices', App\Models\Device\DeviceController::class);
Route::apiResource('/servicenow/incidents', App\Http\Controllers\ServiceNowV2\IncidentController::class);
Route::apiResource('/servicenow/locations', App\Http\Controllers\ServiceNowV2\LocationController::class);
Route::apiResource('/servicenow/users', App\Http\Controllers\ServiceNowV2\UserController::class);
Route::apiResource('/servicenow/circuits', App\Http\Controllers\ServiceNowV2\CircuitController::class);
Route::apiResource('/netbox/devices', App\Http\Controllers\Netbox\DCIM\DevicesController::class)->names('netbox.devices');
Route::apiResource('/netbox/sites', App\Http\Controllers\Netbox\DCIM\SitesController::class)->names('netbox.sites');
Route::get('/netbox/prefixes/{id}/dhcp/generate', [App\Http\Controllers\Netbox\DCIM\PrefixesController::class, 'generateDhcpParams']);
Route::apiResource('/netbox/prefixes', App\Http\Controllers\Netbox\DCIM\PrefixesController::class)->names('netbox.prefixes');

//Route::get('/mist/device', [App\Models\Mist\MistController::class, 'getDeviceInventory']);
//Route::get('/mist/device/{deviceid}/', [App\Models\Mist\MistController::class, 'getDeviceInventory']);
//Route::get('/mist/device/{deviceid}/sitedevice', [App\Models\Mist\MistController::class, 'getDeviceInventory']);
//Route::get('/mist/device/{deviceid}/stats', [App\Models\Mist\MistController::class, 'getDeviceInventory']);
//Route::get('/mist/device/{deviceid}/portdetails', [App\Models\Mist\MistController::class, 'getDeviceInventory']);
//Route::get('/mist/site/{siteid}/device/{deviceid}', [App\Models\Mist\MistController::class, 'getDeviceInventoryById']);
//Route::get('/mist/site/{siteid}/device/{deviceid}/stats', [App\Models\Mist\MistController::class, 'SiteDeviceSummaryBySiteName']);
//Route::get('/mist/site/{siteid}/device/{deviceid}/portdetails', [App\Models\Mist\MistController::class, 'SiteDeviceSummaryBySiteName']);

Route::get('/mist/site', [App\Models\Mist\MistController::class, 'Sites']);
Route::get('/mist/site/summary', [App\Models\Mist\MistController::class, 'SitesSummary']);
Route::get('/mist/site/{siteid}/devicesummary', [App\Models\Mist\MistController::class, 'SiteDeviceSummary']);
Route::get('/mist/site/{siteid}/devices', [App\Models\Mist\MistController::class, 'SiteDevices']);
Route::get('/mist/site/{siteid}/device/{deviceid}/details', [App\Models\Mist\MistController::class, 'SiteDeviceSummaryDetails']);
Route::post('/mist/claim/{sitecode?}', [App\Models\Mist\MistController::class, 'claimDevices']);
Route::get('/mist/site/{siteid}/wirelessclientstats', [App\Models\Mist\MistController::class, 'getWirelessClientStats']);
Route::get('/mist/site/{siteid}/wiredclientstats', [App\Models\Mist\MistController::class, 'getWiredClientStats']);
Route::get('/mist/device/serial/{serial}', [App\Models\Mist\MistController::class, 'DeviceBySerial']);
Route::get('/mist/device/mac/{mac}', [App\Models\Mist\MistController::class, 'DeviceByMac']);
Route::get('/mist/device/{id}', [App\Models\Mist\MistController::class, 'DeviceById']);

Route::get('provisioning/snowlocations', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getSnowLocations']);
Route::get('provisioning/snowlocation/{sitecode}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getSnowLocation']);

Route::get('provisioning/netbox/devicetypes', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getNetboxDeviceTypesSummarized']);
Route::get('provisioning/netbox/mobetypes', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getMobeTypeDropdown']);
Route::get('provisioning/netboxsite/{sitecode}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getNetboxSite']);
Route::post('provisioning/netboxsite/{sitecode}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployNetboxSite']);
Route::post('provisioning/netboxsite/{sitecode}/devices', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployNetboxDevices']);
Route::get('provisioning/netboxsite/{sitecode}/addresses/{qty?}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getAvailableProvIps']);

Route::get('provisioning/dhcp/generate/{sitecode}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'generateSiteDhcpParams']);
Route::get('provisioning/dhcp/{sitecode}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getKeaDhcpScopes']);
Route::get('provisioning/dhcp/overlap/{network}/{bitmask}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getDhcpScopeOverlap']);
Route::post('provisioning/dhcp/{sitecode}/vlan/{vlan}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployDhcpScope']);
Route::post('provisioning/dhcp/{sitecode}/subnet/{subnet}/{length}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployDhcpScopeByPrefix']);
Route::post('provisioning/dhcp/{sitecode}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployDhcpScopes']);

Route::get('provisioning/dhcp/{sitecode}/gizmo', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getGizmoDhcpScopes']);

Route::get('provisioning/mist/deviceprofiles', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'getMistDeviceProfiles']);
Route::post('provisioning/mist/site/{sitecode}', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployMistSite']);
Route::post('provisioning/mist/site/{sitecode}/devices', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployMistDevices']);
Route::post('provisioning/mist/site/{sitecode}/device', [App\Http\Controllers\Provisioning\ProvisioningController::class, 'deployMistDevice']);

Route::get('deprovisioning/snowlocations/{days?}', [App\Http\Controllers\Deprovisioning\DeprovisioningController::class, 'getSnowLocations']);
Route::delete('deprovisioning/mist/site/{sitecode}', [App\Http\Controllers\Deprovisioning\DeprovisioningController::class, 'deleteMistSite']);
Route::delete('deprovisioning/mist/site/{sitecode}/devices', [App\Http\Controllers\Deprovisioning\DeprovisioningController::class, 'unassignMistDevices']);
Route::delete('deprovisioning/dhcp/{sitecode}', [App\Http\Controllers\Deprovisioning\DeprovisioningController::class, 'deleteSiteDhcpScopes']);
Route::delete('deprovisioning/dhcp/scope/{scope}', [App\Http\Controllers\Deprovisioning\DeprovisioningController::class, 'deleteDhcpScope']);
Route::get('deprovisioning/dhcp/{sidecode}/todelete', [App\Http\Controllers\Deprovisioning\DeprovisioningController::class, 'dhcpScopesToDelete']);

Route::delete('deprovisioning/netbox/site/{sitecode}', [App\Http\Controllers\Deprovisioning\DeprovisioningController::class, 'deleteNetboxSite']);

Route::get('validation/netboxsite/{sitecode}', [App\Http\Controllers\Validation\ValidationController::class, 'validateNetboxSite']);

Route::get('management/netbox/{sitecode}/devices/', [App\Http\Controllers\Management\ManagementController::class, 'getSiteSummary']);
Route::get('management/netbox/sites/', [App\Http\Controllers\Management\ManagementController::class, 'getNetboxSites']);
Route::get('management/search', [App\Http\Controllers\Management\ManagementController::class, 'searchOutputs']);
Route::post('management/netbox/webhook/device', [App\Http\Controllers\Management\ManagementController::class, 'syncNetboxDevice'])->middleware('netbox.webhook');
Route::post('management/netbox/webhook/virtual-machine', [App\Http\Controllers\Management\ManagementController::class, 'syncNetboxVirtualMachine'])->middleware('netbox.webhook');

Route::get('dhcp/subnetv4', [App\Http\Controllers\Dhcp\DhcpController::class, 'index']);
Route::post('dhcp/subnetv4', [App\Http\Controllers\Dhcp\DhcpController::class, 'store']);
Route::delete('dhcp/subnetv4/{id}', [App\Http\Controllers\Dhcp\DhcpController::class, 'destroyById'])->where('id', '[0-9]+');
Route::delete('dhcp/subnetv4/{subnet}/{length}', [App\Http\Controllers\Dhcp\DhcpController::class, 'destroyBySubnet']);
Route::get('dhcp/sitesummary/{sitecode}', [App\Http\Controllers\Dhcp\DhcpController::class, 'sitesummary']);

Route::get('dhcp/reservationv4', [App\Http\Controllers\Dhcp\DhcpController::class, 'reservationIndex']);
Route::post('dhcp/reservationv4', [App\Http\Controllers\Dhcp\DhcpController::class, 'reservationStore']);
Route::patch('dhcp/reservationv4', [App\Http\Controllers\Dhcp\DhcpController::class, 'reservationUpdate']);
Route::delete('dhcp/reservationv4/ip/{ip}', [App\Http\Controllers\Dhcp\DhcpController::class, 'reservationDestroyByIp']);
Route::delete('dhcp/reservationv4/mac/{mac}', [App\Http\Controllers\Dhcp\DhcpController::class, 'reservationDestroyByMac']);

Route::get('dhcp/leasev4', [App\Http\Controllers\Dhcp\DhcpController::class, 'leaseIndex']);
Route::post('dhcp/leasev4', [App\Http\Controllers\Dhcp\DhcpController::class, 'leaseStore']);
Route::patch('dhcp/leasev4', [App\Http\Controllers\Dhcp\DhcpController::class, 'leaseUpdate']);
Route::delete('dhcp/leasev4/ip/{ip}', [App\Http\Controllers\Dhcp\DhcpController::class, 'leaseDestroyByIp']);

Route::get('dhcp/gizmo', [App\Http\Controllers\Dhcp\DhcpController::class, 'gizmoIndex']);
Route::get('dhcp/gizmo/{id}/reservations', [App\Http\Controllers\Dhcp\DhcpController::class, 'gizmoReservations']);
Route::get('dhcp/gizmo/{id}/leases', [App\Http\Controllers\Dhcp\DhcpController::class, 'gizmoLeases']);
Route::get('dhcp/gizmo/overlap/{network}/{bitmask}', [App\Http\Controllers\Dhcp\DhcpController::class, 'gizmoOverlap']);

Route::get('reports/sitesubnets', [App\Http\Controllers\Reports\ReportsController::class, 'siteSubnetReport']);
Route::get('reports/dhcp/orphanedscopes', [App\Http\Controllers\Reports\ReportsController::class, 'getOrphanedDhcpScopes']);
Route::get('reports/opengear/status', [App\Http\Controllers\Reports\ReportsController::class, 'getOpengearStatus']);
Route::get('reports/mist/firmware', [App\Http\Controllers\Reports\ReportsController::class, 'getMistFirmwareMismatches']);

Route::get('diagrams', [App\Models\Diagram\DiagramController::class, 'index']);
Route::get('diagrams/generate/{site_id}', [App\Models\Diagram\DiagramController::class, 'generate']);
Route::get('diagrams/{id}', [App\Models\Diagram\DiagramController::class, 'find']);

Route::get('logs', [App\Http\Controllers\Log\LogController::class, 'index']);
Route::get('logs/{id}', [App\Http\Controllers\Log\LogController::class, 'show']);

Route::get('outputs', [App\Http\Controllers\Output\OutputController::class, 'index']);
Route::get('outputs/{id}', [App\Http\Controllers\Output\OutputController::class, 'show']);

Route::get('snipeit/hardware', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'getAssets']);
Route::get('snipeit/hardware/byserial/{serial}', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'getAssetsBySerial']);
Route::get('snipeit/locations', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'getLocations']);
Route::get('snipeit/categories', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'getCategories']);
Route::get('snipeit/models', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'getModels']);
Route::get('snipeit/statuslabels', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'getStatusLabels']);
Route::post('snipeit/hardware', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'createAsset']);
Route::post('snipeit/hardware/{serial}/checkout', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'checkoutAsset']);
Route::post('snipeit/hardware/{serial}/checkin', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'checkinAsset']);
Route::patch('snipeit/hardware/{serial}', [App\Http\Controllers\SnipeIT\SnipeITController::class, 'updateAsset']);
