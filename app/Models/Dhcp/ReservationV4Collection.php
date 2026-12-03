<?php

namespace App\Models\Dhcp;

use Illuminate\Support\Collection;

class ReservationV4Collection extends Collection
{
    /**
     * Filter reservations by client ID. Separators and case are ignored, so Kea's
     * "aa:bb:cc" matches a generated "AABBCC". An empty client ID matches nothing.
     *
     * @param  string  $clientId
     * @return static
     */
    public function findByClientId(string $clientId): static
    {
        $clientId = ReservationV4::normalizeDhcpId($clientId);
        if ($clientId === '') {
            return new static([]);
        }
        return $this->filter(function ($reservation) use ($clientId) {
            return isset($reservation->clientId) && ReservationV4::normalizeDhcpId($reservation->clientId) === $clientId;
        })->values();
    }

    /**
     * Filter reservations by hardware (MAC) address. Separators and case are ignored,
     * so Kea's "aa:bb:cc:dd:ee:ff" matches a generated "aabbccddeeff". An empty MAC matches nothing.
     *
     * @param  string  $hwAddress
     * @return static
     */
    public function findByHwAddress(string $hwAddress): static
    {
        $hwAddress = ReservationV4::normalizeDhcpId($hwAddress);
        if ($hwAddress === '') {
            return new static([]);
        }
        return $this->filter(function ($reservation) use ($hwAddress) {
            return isset($reservation->hwAddress) && ReservationV4::normalizeDhcpId($reservation->hwAddress) === $hwAddress;
        })->values();
    }

    /**
     * Find values shared by more than one reservation in this collection: description
     * (case-insensitive), IP, hwAddress and clientId (separators/case ignored). Empty values are ignored.
     * Every key in a returned group is a conflict; a reservation can appear in several groups.
     *
     * @return array<int, array{type: string, value: string, keys: array<int|string>}>
     *         type is one of name, ip, mac, clientid; keys are this collection's keys.
     */
    public function findDuplicates(): array
    {
        $index = [];
        foreach ($this->items as $key => $reservation) {
            $values = [
                'name'     => strtolower($reservation->usercontext->description ?? ''),
                'ip'       => (string) ($reservation->ipAddress ?? ''),
                'mac'      => ReservationV4::normalizeDhcpId($reservation->hwAddress ?? null),
                'clientid' => ReservationV4::normalizeDhcpId($reservation->clientId ?? null),
            ];
            foreach ($values as $type => $value) {
                if ($value !== '') {
                    $index[$type][$value][] = $key;
                }
            }
        }

        $duplicates = [];
        foreach ($index as $type => $byValue) {
            foreach ($byValue as $value => $keys) {
                if (count($keys) > 1) {
                    $duplicates[] = ['type' => $type, 'value' => (string) $value, 'keys' => $keys];
                }
            }
        }
        return $duplicates;
    }

    /**
     * Filter reservations by IP address (case-sensitive; not needed for IPs, but kept consistent).
     *
     * @param  string  $ipAddress
     * @return static
     */
    public function findByIpAddress(string $ipAddress): static
    {
        return $this->filter(function ($reservation) use ($ipAddress) {
            return isset($reservation->ipAddress) && $reservation->ipAddress === $ipAddress;
        })->values();
    }
}
