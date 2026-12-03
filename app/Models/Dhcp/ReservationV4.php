<?php

namespace App\Models\Dhcp;

use App\Models\Dhcp\BaseModel;
use App\Models\Dhcp\ReservationV4Collection as Collection;

#[\AllowDynamicProperties]
class ReservationV4 extends BaseModel
{
    protected static $model = "reservationv4";

    /** Prefix on the usercontext description of reservations managed by NETMAN. */
    public const DESCRIPTION_PREFIX = 'NETMAN-';

    /**
     * Override hydrateMany to return a ReservationV4Collection instead of a plain Collection.
     * The Collection alias in this file resolves to ReservationV4Collection.
     */
    public static function hydrateMany($response): Collection
    {
        return new Collection(parent::hydrateMany($response)->all());
    }

    /**
     * Find a single DHCPv4 reservation by IP address.
     * GET reservationv4/ip/{ipaddress}
     *
     * TODO: Verify response shape from kea API and adjust unwrapping if needed.
     */
    public static function findByIp(string $ip)
    {
        if (!$ip) {
            return null;
        }
        $path = static::getPath() . '/ip/' . $ip;
        $response = static::getQuery()->get($path);
        if(isset($response[0]->arguments->hosts[0]))
        {
            return static::hydrateOne($response[0]->arguments->hosts[0]);
        } else {
            return null;
        }

    }

    /**
     * Delete a DHCPv4 reservation by IP address.
     * DELETE reservationv4/ip/{ipaddress}
     */
    public static function deleteByIp(string $ip)
    {
        if (!$ip) {
            return null;
        }
        $path = static::getPath() . '/ip/' . $ip;
        return static::getQuery()->delete($path);
    }

    /**
     * Find a single DHCPv4 reservation by MAC address.
     * GET reservationv4/mac/{macaddress}
     *
     * TODO: Verify response shape from kea API and adjust unwrapping if needed.
     */
    public static function findByMac(string $mac)
    {
        if (!$mac) {
            return null;
        }
        $path = static::getPath() . '/mac/' . $mac;
        $response = static::getQuery()->get($path);
        if(isset($response[0]->arguments->hosts[0]))
        {
            return static::hydrateOne($response[0]->arguments->hosts[0]);
        } else {
            return null;
        }
    }

    /**
     * Find a single DHCPv4 reservation by client ID (option 61).
     * GET reservationv4/clientid/{clientid}
     *
     * TODO: Verify response shape from kea API and adjust unwrapping if needed.
     */
    public static function findByClientid(string $clientid)
    {
        if (!$clientid) {
            return null;
        }
        $path = static::getPath() . '/clientid/' . $clientid;
        $response = static::getQuery()->get($path);
        if(isset($response[0]->arguments->hosts[0]))
        {
            return static::hydrateOne($response[0]->arguments->hosts[0]);
        } else {
            return null;
        }

    }

    /**
     * Delete a DHCPv4 reservation by MAC address.
     * DELETE reservationv4/mac/{macaddress}
     */
    public static function deleteByMac(string $mac)
    {
        if (!$mac) {
            return null;
        }
        $path = static::getPath() . '/mac/' . $mac;
        return static::getQuery()->delete($path);
    }

    /**
     * Get all DHCPv4 reservations for a given subnet.
     * GET reservationv4/subnet/{subnet}
     *
     * TODO: Verify response shape from kea API and adjust unwrapping if needed.
     */
    public static function allBySubnet(string $subnet)
    {
        if (!$subnet) {
            return collect([]);
        }
        $path = static::getPath() . '/subnet/' . $subnet;
        $response = static::getQuery()->get($path);
        return static::hydrateMany($response[0]->arguments->hosts);
    }

    /**
     * Create a new DHCPv4 reservation.
     * POST /api/dhcp/reservationv4
     *
     * @param  string  $ipaddress    The IP address to reserve.
     * @param  string  $hwaddress    The MAC/hardware address of the client.
     * @param  string  $description  A human-readable description for the reservation.
     */
    public static function create(string $ipaddress, string $hwaddress, string $description)
    {
        $body = [
            'ipaddress'   => $ipaddress,
            'hwaddress'   => $hwaddress,
            'usercontext' => [
                'description' => $description,
            ],
        ];
        return static::getQuery()->post(static::getPath(), $body);
    }

    /**
     * Create a DHCPv4 reservation in Kea from a raw reservation object.
     * POST /api/dhcp/reservationv4
     *
     * Takes the output of generateKeaReservation() (or Devices/VirtualChassis::generateKeaReservation()) as-is.
     *
     * @param  object|null  $reservation  Raw Kea reservation object; null is a no-op.
     * @return mixed|null   Decoded API response, or null when $reservation is null.
     * @throws \InvalidArgumentException  If subnetId, ipAddress, or both hwAddress and clientId are missing.
     * @throws \RuntimeException          If Kea reports a non-zero result.
     */
    public static function createRaw(?object $reservation)
    {
        if (!$reservation) {
            return null;
        }

        if (!isset($reservation->subnetId) || empty($reservation->ipAddress)
            || (empty($reservation->hwAddress) && empty($reservation->clientId))) {
            throw new \InvalidArgumentException('Reservation requires subnetId, ipAddress, and hwAddress or clientId.');
        }

        $body = json_decode(json_encode($reservation), true);
        $response = static::getQuery()->post(static::getPath(), $body);

        // Kea replies {result, text, arguments}, possibly wrapped in an array; result 0 = success.
        $reply = is_array($response) ? ($response[0] ?? null) : $response;
        if (isset($reply->result) && (int) $reply->result !== 0) {
            throw new \RuntimeException("Kea failed to create reservation for {$reservation->ipAddress}: " . ($reply->text ?? 'unknown error'));
        }

        return $response;
    }

    /**
     * Build a raw Kea DHCPv4 reservation object (suitable for createRaw()) from raw values.
     *
     * @param string $name     Device name; stored as "NETMAN-<name>" in the description.
     * @param string $clientId MAC address or option 61 client-id (any separators).
     * @param bool   $option61 true = clientId is an option 61 client-id, false = MAC (hw-address).
     * @param string   $ip       Reserved IPv4 address; must fall inside an existing Kea subnet.
     * @param int|null $subnetId Kea subnet ID containing $ip. If omitted, it is looked up live from Kea
     *                           (one API call). If provided, it is trusted as-is and NOT validated
     *                           against $ip; the caller is responsible for it being correct.
     * @return object|null       null if the client ID is empty, or (when $subnetId is omitted) no Kea subnet contains the IP.
     */
    public static function generateKeaReservation(string $name, string $clientId, bool $option61, string $ip, ?int $subnetId = null): ?object
    {
        $clientId = static::normalizeDhcpId($clientId);
        if (!$clientId) {
            return null;
        }

        if ($subnetId === null) {
            $scope = SubnetV4::findByIp($ip);
            if (!isset($scope->id)) {
                return null;
            }
            $subnetId = (int) $scope->id;
        }

        return (object) [
            'subnetId'            => $subnetId,
            'hwAddress'           => $option61 ? null : $clientId,
            'clientId'            => $option61 ? $clientId : null,
            'ipAddress'           => $ip,
            'usercontext'         => (object) ['description' => static::DESCRIPTION_PREFIX . $name],
            //'useOption61ClientId' => $option61,
        ];
    }

    /** Strip separators and lowercase: "AA:BB-cc.dd" => "aabbccdd". */
    public static function normalizeDhcpId(?string $value): string
    {
        return strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string) $value));
    }

    /**
     * Whether an existing Kea reservation fully matches a generated one:
     * same IP, hwAddress, clientId and description (description case-insensitive).
     * hwAddress/clientId are normalized (Kea returns colon-separated, generated is bare hex);
     * a missing value counts as empty, so a hwAddress reservation never matches a clientId one.
     *
     * @param object $existing  Reservation from Kea (e.g. a ReservationV4).
     * @param object $generated Reservation from generateKeaReservation().
     */
    public static function matches(object $existing, object $generated): bool
    {
        return ($existing->ipAddress ?? null) === ($generated->ipAddress ?? null)
            && static::normalizeDhcpId($existing->hwAddress ?? null) === static::normalizeDhcpId($generated->hwAddress ?? null)
            && static::normalizeDhcpId($existing->clientId ?? null) === static::normalizeDhcpId($generated->clientId ?? null)
            && strcasecmp($existing->usercontext->description ?? '', $generated->usercontext->description ?? '') === 0;
    }

    /**
     * Update an existing DHCPv4 reservation.
     * PATCH /api/dhcp/reservationv4
     *
     * @param  string  $ipaddress    The IP address of the reservation to update.
     * @param  string  $hwaddress    The new MAC/hardware address of the client.
     * @param  string  $description  The new description for the reservation.
     */
    public static function update(string $ipaddress, string $hwaddress, string $description)
    {
        $body = [
            'ipaddress'   => $ipaddress,
            'hwaddress'   => $hwaddress,
            'usercontext' => [
                'description' => $description,
            ],
        ];
        return static::getQuery()->patch(static::getPath(), $body);
    }

    public function delete()
    {
        if(isset($this->ipAddress) && $this->ipAddress)
        {
            $response = static::deleteByIp($this->ipAddress);
            if(isset($response[0]->result) && $response[0]->result == 0)
            {
                return true;
            } else {
                return false;
            }
        }
    }
}
