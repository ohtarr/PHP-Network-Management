<?php

namespace App\Models\Netbox\DCIM;

use App\Models\Netbox\BaseModel;
use App\Models\Netbox\IPAM\Prefixes;
use App\Models\Netbox\IPAM\Vrfs;
use App\Models\Netbox\IPAM\Roles;
use App\Models\Netbox\IPAM\Asns;
use App\Models\Netbox\DCIM\Locations;
use App\Models\Netbox\DCIM\DeviceTypes;
use App\Models\ServiceNowV2\Location;
use App\Models\Gizmo\Dhcp;
use App\Models\Mist\Site;
use App\Models\Mist\RfTemplate;
use App\Models\Mist\NetworkTemplate;
use App\Models\Mist\GatewayTemplate;
use App\Models\Mist\SiteGroup;
use App\Models\Dhcp\SubnetV4;

#[\AllowDynamicProperties]
class Sites extends BaseModel
{
    protected $app = "dcim";
    protected $model = "sites";

    public function vlanToRoleMapping()
    {
        return [
            1   =>  1,
            5   =>  2,
            9   =>  3,
            13  =>  4,
        ];
    }

    public function formatAddress()
    {
        $address = [
            'street_number' =>  "",
            'street_predirectional' =>  "",
            'street_name' =>  "",
            'street_suffix' =>  "",
            'street_postdirectional' =>  "",
            'street2_secondaryunitindicator' =>  "",
            'street2_secondarynumber' =>  "",
            'city' =>  "",
            'state' =>  "",
            'postal_code' =>  "",
            'country' =>  "",
            'full'  =>  "",

        ];
        $line1 = "";
        $line2 = "";
        $line3 = "";
        if(isset($this->custom_fields->STREET_NUMBER))
        {
            $address['street_number'] = $this->custom_fields->STREET_NUMBER;
            $line1 .= $this->custom_fields->STREET_NUMBER . " ";
        }
        if(isset($this->custom_fields->STREET_PREDIRECTIONAL))
        {
            $address['street_predirectional'] = $this->custom_fields->STREET_PREDIRECTIONAL;
            $line1 .= $this->custom_fields->STREET_PREDIRECTIONAL . " ";
        }
        if(isset($this->custom_fields->STREET_NAME))
        {
            $address['street_name'] = $this->custom_fields->STREET_NAME;    
            $line1 .= $this->custom_fields->STREET_NAME . " ";
        }
        if(isset($this->custom_fields->STREET_SUFFIX))
        {
            $address['street_suffix'] = $this->custom_fields->STREET_SUFFIX; 
            $line1 .= $this->custom_fields->STREET_SUFFIX;
        }
        if(isset($this->custom_fields->STREET_POSTDIRECTIONAL))
        {
            $address['street_postdirectional'] = $this->custom_fields->STREET_POSTDIRECTIONAL;
            $line1 .= " " . $this->custom_fields->STREET_POSTDIRECTIONAL;
        }
        if(isset($this->custom_fields->STREET_SECONDARYUNITINDICATOR))
        {
            $address['street2_secondaryunitindicator'] = $this->custom_fields->STREET_SECONDARYUNITINDICATOR;
            $line2 .= $this->custom_fields->STREET_SECONDARYUNITINDICATOR . " ";
        }
        if(isset($this->custom_fields->STREET_SECONDARYNUMBER))
        {
            $address['street2_secondarynumber'] = $this->custom_fields->STREET_SECONDARYNUMBER;
            $line2 .= $this->custom_fields->STREET_SECONDARYNUMBER;
        }
        if(isset($this->custom_fields->CITY))
        {
            $address['city'] = $this->custom_fields->CITY;
            $line3 .= $this->custom_fields->CITY . ", ";
        }
        if(isset($this->custom_fields->STATE))
        {
            $address['state'] = $this->custom_fields->STATE;
            $line3 .= $this->custom_fields->STATE . " ";
        }
        if(isset($this->custom_fields->POSTAL_CODE))
        {
            $address['postal_code'] = $this->custom_fields->POSTAL_CODE;
            $line3 .= $this->custom_fields->POSTAL_CODE;
        }
        if(isset($this->custom_fields->COUNTRY))
        {
            $address['country'] = $this->custom_fields->COUNTRY;
        }
        $full = "";
        if($line1)
        {
            $full .= $line1 . PHP_EOL;
        }
        if($line2)
        {
            $full .= $line2 . PHP_EOL;
        }
        if($line3)
        {
            $full .= $line3;
        }
        $address['full'] = $full;
        return $address;
    }

    public function addressExists()
    {
        if(
            $this->custom_fields->STREET_NAME &&
            $this->custom_fields->CITY &&
            $this->custom_fields->STATE &&
            $this->custom_fields->POSTAL_CODE &&
            $this->custom_fields->COUNTRY
        )
        {
            return true;
        }
    }

    public function address()
    {
        if($this->addressExists())
        {
            return $this->formatAddress();
        }
    }

    public function coordinates()
    {
        if($this->latitude && $this->longitude)
        {
            return [
                'latitude'  =>  $this->latitude,
                'longitude' =>  $this->longitude,
            ];
        }
    }

    public function polling()
    {
        if($this->custom_fields->POLLING === true)
        {
            return true;
        }
        return false;
    }

    public function alerting()
    {
        if($this->custom_fields->ALERT === true)
        {
            return true;
        }
        return false;
    }

    public function devices()
    {
        return Devices::where('site_id', $this->id)->get();        
    }

    public function prefixes()
    {
        return Prefixes::where('site_id', $this->id)->get();
    }

    public function getActivePrefixes()
    {
        return Prefixes::where('site_id', $this->id)->where('status', 'active')->get();
    }

    public function getSupernets()
    {
        return Prefixes::where('site_id', $this->id)->where('role_id',6)->get();
    }

    public function getProvisioningSupernet()
    {
        return Prefixes::where('site_id', $this->id)->where('role_id',6)->where('mask_length',20)->first();
    }

    public function getWiredPrefix()
    {
        $role = Roles::where('name','WIRED')->first();
        if(!isset($role->id))
        {
            return null;
        }
        return Prefixes::where('site_id',$this->id)->where('status','active')->where('role_id', $role->id)->first();
    }

    public function getWirelessPrefix()
    {
        $role = Roles::where('name','WIRELESS')->first();
        if(!isset($role->id))
        {
            return null;
        }
        return Prefixes::where('site_id',$this->id)->where('status','active')->where('role_id', $role->id)->first();
    }

    public function getVoicePrefix()
    {
        $role = Roles::where('name','VOICE')->first();
        if(!isset($role->id))
        {
            return null;
        }
        return Prefixes::where('site_id',$this->id)->where('status','active')->where('role_id', $role->id)->first();
    }

    public function getRestrictedPrefix()
    {
        $role = Roles::where('name','RESTRICTED')->first();
        if(!isset($role->id))
        {
            return null;
        }
        return Prefixes::where('site_id',$this->id)->where('status','active')->where('role_id', $role->id)->first();
    }

    public function getAsns()
    {
        $asns = [];
        foreach($this->asns as $asn)
        {
            $asns[] = Asns::find($asn->id);
        }
        return collect($asns);

    }

    public function getPrimaryAsn()
    {
        return $this->getAsns()->first();
    }

    public function assignNextAvailableAsn()
    {

    }

    public function generateSiteNetworks($vlan = null)
    {
        $supernet = $this->getProvisioningSupernet();
        if(!isset($supernet->id))
        {
            return null;
        }
        $vrf = $supernet->getVrf();
        if(!isset($vrf->id))
        {
            $vrf = Vrfs::where('name', 'V102:OFFICE')->first();
        }

        if($vrf->name == "V101:DATACENTER")
        {
            $dns1 = '10.252.13.134';
            $dns2 = '10.252.13.133';
            $dns3 = '10.252.13.135';
        } else {
            $dns1 = '10.251.12.189';
            $dns2 = '10.251.12.190';
        }

        $IPV4LONG = ip2long($supernet->network());
        $params[1] = [
            "network"		=> long2ip($IPV4LONG),
            "netmask"		=> "255.255.252.0",
            "bitmask"       => 22,
            "description"	=> $this->name . " - VLAN1 - WIRED",
            "status"        => "active",
            "role"          => $this->vlanToRoleMapping()[1],
            "vrf"           => $vrf->id,
            "start_address" => long2ip($IPV4LONG + 10),
            "end_address"   => long2ip($IPV4LONG + 1010),
            "gateway"       => long2ip($IPV4LONG + 1),
            "dns1"          => $dns1,
            "dns2"          => $dns2,
        ];
        if(isset($dns3))
        {
            $params[1]['dns3'] = $dns3;
        }
        $IPV4LONG = $IPV4LONG + 1024;
        $params[5] = [
            "network"		=> long2ip($IPV4LONG),
            "netmask"		=> "255.255.252.0",
            "bitmask"       => 22,
            "description"	=> $this->name . " - VLAN5 - WIRELESS",
            "status"        => "active",
            "role"          => $this->vlanToRoleMapping()[5],
            "vrf"           => $vrf->id,
            "start_address" => long2ip($IPV4LONG + 10),
            "end_address"   => long2ip($IPV4LONG + 1010),
            "gateway"       => long2ip($IPV4LONG + 1),
            "dns1"          => $dns1,
            "dns2"          => $dns2,
            "duration"      => 28800,
        ];
        if(isset($dns3))
        {
            $params[5]['dns3'] = $dns3;
        }
        $IPV4LONG = $IPV4LONG + 1024;
        $params[9] = [
            "network"		=> long2ip($IPV4LONG),
            "netmask"		=> "255.255.252.0",
            "bitmask"       => 22,
            "description"	=> $this->name . " - VLAN9 - VOICE",
            "status"        => "active",
            "role"          => $this->vlanToRoleMapping()[9],
            "vrf"           => $vrf->id,
            "start_address" => long2ip($IPV4LONG + 10),
            "end_address"   => long2ip($IPV4LONG + 1010),
            "gateway"       => long2ip($IPV4LONG + 1),
            "dns1"          => $dns1,
            "dns2"          => $dns2,
        ];
        if(isset($dns3))
        {
            $params[9]['dns3'] = $dns3;
        }
        $params[9]['cm1'] = "10.252.11.14";
        $params[9]['cm2'] = "10.252.22.14";
        $IPV4LONG = $IPV4LONG + 1024;
        $params[13] = [
            "network"		=> long2ip($IPV4LONG),
            "netmask"		=> "255.255.254.0",
            "bitmask"       => 23,
            "description"	=> $this->name . " - VLAN13 - RESTRICTED",
            "status"        => "active",
            "role"          => $this->vlanToRoleMapping()[13],
            "vrf"           => $vrf->id,
            "start_address" => long2ip($IPV4LONG + 10),
            "end_address"   => long2ip($IPV4LONG + 500),
            "gateway"       => long2ip($IPV4LONG + 1),
            "dns1"          => $dns1,
            "dns2"          => $dns2,
        ];
        if(isset($dns3))
        {
            $params[13]['dns3'] = $dns3;
        }

        if(!$vlan)
        {
            return $params;
        } elseif($vlan && isset($params[$vlan])){
            return $params[$vlan];
        } else {
            return null;
        }
    }

    public function deployActivePrefix($vlan)
    {
        $provprefix = $this->generateSiteNetworks($vlan);

        $params = [
            //'site'          =>  $this->id,
            'scope_type'    =>  'dcim.site',
            'scope_id'      =>  $this->id,
            'prefix'        =>  $provprefix['network'] . "/" . $provprefix['bitmask'],
            'status'        =>  $provprefix['status'],
            'description'   =>  $provprefix['description'],
            'role'          =>  $provprefix['role'],
            'vrf'           =>  $provprefix['vrf'],
        ];
        $prefix = Prefixes::where("prefix", $provprefix['network'] . "/" . $provprefix['bitmask'])->where('vrf_id',$provprefix['vrf'])->first();
        if(!isset($prefix->id))
        {
            $prefix = Prefixes::create($params);
        }
        return $prefix;
    }

    public function deployDhcpScope($vlan)
    {
        $scope = null;
        if(!$vlan)
        {
            return null;
        }
        if(!isset($this->vlanToRoleMapping()[$vlan]))
        {
            return null;
        }
        $roleid = $this->vlanToRoleMapping()[$vlan];
        //$prefix = Prefixes::where('site_id',$this->id)->where('status','active')->where('role_id',$roleid)->first();
        $prefix = Prefixes::where('scope_type',"dcim.site")->where('scope_id', $this->id)->where('status','active')->where('role_id',$roleid)->first();
        if(!isset($prefix->id))
        {
            return null;
        }
        try{
            $scope = $prefix->deployDhcpScope();
        } catch (\Exception $e) {
            
        }
        return $scope;
    }

    public function getGizmoDhcpScopesBySitecode()
    {
        return Dhcp::getScopesBySitecode($this->name);
    }

    public function getGizmoDhcpScopesByPrefixes()
    {
        $dhcp = [];
        $active = $this->getActivePrefixes();
        foreach($active as $prefix)
        {
            $scope = $prefix->getGizmoDhcpScope();
            if(isset($scope->scopeID))
            {
                $dhcp[] = $scope;
            }

        }
        return collect($dhcp);
    }

    public function getGizmoDhcpScopesBySupernets()
    {
        $supernets = $this->getSupernets();
        $scopes = [];
        foreach($supernets as $supernet)
        {
            $snscopes = Dhcp::findOverlap($supernet->network(), $supernet->length());
            foreach($snscopes as $snscope)
            {
                $scopes[] = $snscope;
            }
        }
        return collect($scopes);
    }

    public function getKeaDhcpScopesBySitecode()
    {
        return SubnetV4::allBySite($this->name);
    }

    public function getKeaDhcpScopesByPrefixes()
    {
        $dhcp = [];
        $active = $this->getActivePrefixes();
        foreach($active as $prefix)
        {
            $scope = $prefix->getDhcpScope();
            if(isset($scope->subnet))
            {
                $dhcp[] = $scope;
            }

        }
        return collect($dhcp);
    }

    public function getKeaDhcpScopesBySupernets()
    {
        $supernets = $this->getSupernets();
        $scopes = [];
        foreach($supernets as $supernet)
        {
            $snscopes = SubnetV4::findChildren($supernet->network(), $supernet->length());
            foreach($snscopes as $snscope)
            {
                $scopes[] = $snscope;
            }
        }
        return collect($scopes);
    }

    public function locations()
    {
        $locations = new Locations($this->query);
        return $locations->where('site_id', $this->id)->get();
    }

    public function getDefaultLocation()
    {
        return Locations::where('site_id', $this->id)->where('ordering', 'id')->first();
    }

    public function getServiceNowLocationByName()
    {
        $snowloc = Location::where('name', $this->name)->first();
        if($snowloc)
        {
            return $snowloc;
        }        
    }

    public function getServiceNowLocationById()
    {
        if(isset($this->custom_fields->SNOW_SYSID))
        {
            $snowloc = Location::find($this->custom_fields->SNOW_SYSID);
            if($snowloc)
            {
                return $snowloc;
            }
        }
    }

    public function getServiceNowLocation()
    {
        $snowloc = $this->getServiceNowLocationById();
        if(!$snowloc)
        {
            $snowloc = $this->getServiceNowLocationByName();
        }
        return $snowloc;
    }

    public function generateMistSiteVariables()
    {
        $supernet = $this->getProvisioningSupernet();
        $subnets = $this->generateSiteNetworks();
		if(!$subnets)
		{
			$msg = "Unable to generate Mist Site Variables";
			print $msg . PHP_EOL;
			throw new \Exception($msg);
		}
		$reg = "/(\d{1,3}\.\d{1,3}\.\d{1,3})\.0/";

		$variables = [
			'SITE_CODE'		    =>	strtoupper($this->name),
			'DHCP_1'            =>  config('mist.dhcp_1'),
			'DHCP_2'            =>  config('mist.dhcp_2'),
			'DHCP_3'            =>  config('mist.dhcp_3'),
            'DHCP_4'            =>  config('mist.dhcp_4'),
			'DNS_1'             =>  config('mist.dns_1'),
			'DNS_2'             =>  config('mist.dns_2'),
			'NTP_1'             =>  config('mist.ntp_1'),
			'NTP_2'             =>  config('mist.ntp_2'),
			'NTP_3'             =>  config('mist.ntp_3'),
			'PROBE_IP_1'        =>  config('mist.probe_ip_1'),
			'PROBE_IP_2'        =>  config('mist.probe_ip_2'),
			'DNS_SUFFIX_1'      =>  config('mist.dns_suffix_1'),
			'DNS_SUFFIX_2'      =>  config('mist.dns_suffix_2'),
			'TACACS_PLUS_1'     =>  config('mist.tacacs_plus_1'),
	        'CORP_WIFI_VLAN'   	=>  (int) config('mist.corp_wifi_vlan'),
			'GUEST_WIFI_VLAN'   =>  (int) config('mist.guest_wifi_vlan'),
   			'SITE_AGG_PREFIX'	=>	$supernet->network(),
			'SITE_AGG_MASK'		=>	$supernet->length(),
			'INT_WAN_INET_1'	=>	config('mist.int_wan_inet_1'),
			'INT_WAN_INET_2'	=>	config('mist.int_wan_inet_2'),
			'INT_WAN_KPN_1'		=>	config('mist.int_wan_kpn_1'),
			'INT_LAN_RANGE'		=>	config('mist.int_lan_range'),
		];

		foreach($subnets as $vlan => $subnet)
		{
			unset($hits);
			preg_match($reg, $subnet['network'], $hits);
			$variables['SITE_VLAN_' . $vlan . '_PREFIX'] = $hits[1];
			$variables['SITE_VLAN_' . $vlan . '_MASK'] = $subnet['bitmask'];
		}
		return $variables;
    }

    public function generateMistSiteSettings()
    {
        $variables = $this->generateMistSiteVariables();
		if(!$variables)
		{
			$msg = "Unable to generate Mist Site Settings";
			print $msg . PHP_EOL;
			throw new \Exception($msg);
		}

		$customVersions = DeviceTypes::generateMistCustomVersions();
		if(!is_array($customVersions) || empty($customVersions))
		{
			$customVersions = [];
		}

		$mistsettings = [
			'persist_config_on_device'  =>  1,
			'switch_mgmt'   =>  [
				'root_password' =>  config('mist.local_admin_password'),
			],
			'gateway_mgmt'  =>  [
				'root_password' =>  config('mist.local_admin_password'),
				'app_usage'	=>	1,
				'auto_signature_update' => [
					'enable'		=>	true,
					'time_of_day'	=>	'02:00',
					'day_of_week'	=>	'sun',
				],
			],
			'auto_upgrade'  =>  [
				'enabled'   =>  true,
				'version'   =>  'custom',
				'time_of_day'   =>  '02:00',
				'custom_versions'	=>	$customVersions,
				'day_of_week'   =>  'sun',
			],
			'rogue' => [
				'min_rssi' => -70,
				'min_duration' => 10,
				'enabled' => 1,
				'honeypot_enabled' => 1,
				'whitelisted_bssids' => [
					'0' => null,
				],
				'whitelisted_ssids' => [
					'0' => config('mist.wl_ssid_0'),
					'1' => config('mist.wl_ssid_1'),
					'2' => config('mist.wl_ssid_2'),
					'3' => config('mist.wl_ssid_3'),
				],
			],
			'wids' => [
				'repeated_auth_failures' => [
					'threshold' => 4,
					'duration'  => 60,
				],
			],
		];

		//Setup custom Variables for site.
		$mistsettings['vars'] = $variables;
		
		return $mistsettings;
    }

    public function generateMistSiteParameters()
	{
        $rftemplateid = config('mist.rf_template_id');
        $networktemplateid = config('mist.network_template_id');
        $gatewaytemplateid = config('mist.gateway_template_id');
   		//Check to make sure RF template exists, if not get out of here!
        $rftemplate = RfTemplate::find($rftemplateid);
		if(!$rftemplate)
		{
			$msg = 'RFTEMPLATE does not exist!';
			throw new \Exception($msg);
		}

        $networktemplate = NetworkTemplate::find($networktemplateid);
		if(!$networktemplate)
		{
			$msg = 'NETWORKTEMPLATE does not exist!';
			throw new \Exception($msg);
		}

        $gatewaytemplate = GatewayTemplate::find($gatewaytemplateid);
		if(!$gatewaytemplate)
		{
			$msg = 'GATEWAYTEMPLATE does not exist!';
			throw new \Exception($msg);
		}

		$snowloc = $this->getServiceNowLocation();
		if(!isset($snowloc->sys_id))
		{
			$msg = "No SNOW site found!";
			throw new \Exception($msg);
		}
		if(!$snowloc->latitude || !$snowloc->longitude)
		{
			$msg = "SNOW site missing latitude/longitude!  Please ensure SNOW site has proper coordinates and try again!";
			throw new \Exception($msg);
		}
		$country_format = [
			"USA"   =>  "US",
			"US"	=>	"US",
			"CAN"   =>  "CA",
			"CA"	=>	"CA",
			"MEX"   =>  "MX",
			"MX"	=>	"MX",
		];
		
		if(isset($country_format[$snowloc->country]))
		{
			$countrycode = $country_format[$snowloc->country];			
		} else {
			$msg = "Unsupported Country! (" . $snowloc->country . ")";
			throw new \Exception($msg);
		}

		$params = [
			'name'  => $this->name,
			'address'   =>  '',
			'timezone'	=>	'UTC',
			'country_code'	=>	$countrycode,
			'latlng' => [
				'lat'   =>  $snowloc->latitude,
				'lng'   =>  $snowloc->longitude,
			],
			'rftemplate_id' =>  $rftemplateid,
			'networktemplate_id'    =>  $networktemplateid,
            'gatewaytemplate_id'    =>  $gatewaytemplateid,
            'sitegroup_ids'     =>  $this->generateMistSiteGroups(),
		];
		
		return $params;
	}

    public function generateMistSiteGroups()
	{
		return [
			config('mist.site_group_1'),
			config('mist.site_group_2'),
		];
	}

	public function getMistSite()
	{
		try{
            $site = Site::findByName($this->name);
		} catch (Exception $E) {
			print "Failed to get Mist Location!\n";
			return null;
		}
		return $site;
	}

    public function createMistSite()
	{
 		$mistsite = $this->getMistSite();
		if($mistsite)
		{
			$msg = "Mist Site already exists!";
			print $msg . PHP_EOL;
			throw new \Exception($msg);
		}
		$snowloc = $this->getServiceNowLocation();
		if(!$snowloc)
		{
			$msg = "No SNOW site found!";
			print $msg . PHP_EOL;
			throw new \Exception($msg);
		}
		if($snowloc->u_network_demob_date)
		{
			$msg = 'SNOW site is demobed!  The "Network Demobilization Date" MUST be blank in SNOW location!';
			print $msg . PHP_EOL;
			throw new \Exception($msg);
		}
		$mistsettings = $this->generateMistSiteSettings();
		
		if(!$mistsettings)
		{
			$msg = "Unable to generate Mist Site Settings";
			print $msg . PHP_EOL;
			throw new \Exception($msg);
		}

		$sitegroupids = $this->generateMistSiteGroups();

		$sitegroups = SiteGroup::all();

		//check if site groups exist
		foreach($sitegroupids as $sitegroupid)
		{
			$exists = 0;
			foreach($sitegroups as $sitegroup)
			{
				if($sitegroupid == $sitegroup->id)
				{
					$exists = 1;
					break;
				}
			}
			if($exists == 0)
			{
				$msg = 'SITEGROUP does not exist!';
				print $msg . PHP_EOL;
				throw new \Exception($msg);
			}
		}
	
		$params = $this->generateMistSiteParameters();

        $mistsite = Site::create($params);
		if(!$mistsite)
		{
			$msg = "Failed to create mist site " . $this->data['sitecode'];
			print $msg . PHP_EOL;
			throw new \Exception($msg);
		}
		
//		foreach($sitegroupids as $sitegroupid)
//		{
//          $mistsite = $mistsite->addToSiteGroup($sitegroupid);
//      }
        $mistsite->updateSettings($mistsettings);
		return $mistsite;
	}

    public function getAvailableProvIps($qty = 50)
    {
        $prefix = $this->getWiredPrefix();
        if(!isset($prefix->id))
        {
            return null;
        }
        return $prefix->getAvailableIps($qty);
    }

    public function generateRouterIp()
    {
        return $this->generateSiteNetworks(1)['gateway'];
    }

    public function generateKeaDhcpScopeParams()
    {
        $prefixes = $this->getActivePrefixes();
        $scopeparams = [];
        foreach($prefixes as $prefix)
        {
            $scopeparams[] = $prefix->generateKeaDhcpScopeParams();
        }
        return $scopeparams;
    }

    public function getAllScopes()
    {
        $active = $this->getActivePrefixes();
        $list = [];
        foreach($active as $prefix)
        {
            $list[$prefix->prefix]['netbox_prefix'] = $prefix;
        }
        $scopes = $this->getGizmoDhcpScopesBySitecode();
        foreach($scopes as $gizmoscope)
        {
            $list[$gizmoscope->scopeID . "/" . $gizmoscope->getBitmask()]['gizmo_scope'] = $gizmoscope;
        }
        $scopes = $this->getGizmoDhcpScopesByPrefixes();
        foreach($scopes as $gizmoscope)
        {
            $list[$gizmoscope->scopeID . "/" . $gizmoscope->getBitmask()]['gizmo_scope'] = $gizmoscope;
        }
        $scopes = $this->getGizmoDhcpScopesBySupernets();
        foreach($scopes as $gizmoscope)
        {
            $list[$gizmoscope->scopeID . "/" . $gizmoscope->getBitmask()]['gizmo_scope'] = $gizmoscope;
        }
        $scopes = $this->getKeaDhcpScopesBySupernets();
        foreach($scopes as $keascope)
        {
            $list[$keascope->subnet]['kea_scope'] = $keascope;
        }
        $scopes = $this->getKeaDhcpScopesBySitecode();
        foreach($scopes as $keascope)
        {
            $list[$keascope->subnet]['kea_scope'] = $keascope;
        }
        $scopes = $this->getKeaDhcpScopesByPrefixes();
        foreach($scopes as $keascope)
        {
            $list[$keascope->subnet]['kea_scope'] = $keascope;
        }
        foreach($list as $key => $value)
        {
            if(isset($value['kea_scope']))
            {
                $list[$key]['kea_stats'] = $value['kea_scope']->getStatistics();
            }
            if(isset($value['gizmo_scope']))
            {
                $list[$key]['gizmo_stats'] = $value['gizmo_scope']->getStatistics();
            }
        }
        return $list;
    }

}