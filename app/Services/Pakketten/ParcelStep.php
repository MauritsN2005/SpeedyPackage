<?php

/*
 * Dit zijn de dertien stappen die de applicatie gebruikt. Facturatie volgt op de bezorgstappen.
 */

namespace App\Services\Pakketten;

enum ParcelStep: int
{
    case Registered = 1;
    case Packing = 2;
    case ReadyForPickup = 3;
    case PickedUp = 4;
    case AtDepot = 5;
    case Sorting = 6;
    case ProvincialTransport = 7;
    case AtRegionalHub = 8;
    case Sorted = 9;
    case OutForDelivery = 10;
    case OnTheWayToRecipient = 11;
    case Delivered = 12;
    case ReadyForBilling = 13;

    /**
     * Hier haal ik het Nederlandse label voor de tijdlijn en de statusfilters op.
     */
    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Pakket aangemeld',
            self::Packing => 'Pakket wordt ingepakt',
            self::ReadyForPickup => 'Klaar voor ophalen',
            self::PickedUp => 'Opgehaald door koerier',
            self::AtDepot => 'Aangekomen bij distributiecentrum',
            self::Sorting => 'Pakket wordt gesorteerd',
            self::ProvincialTransport => 'Onderweg naar provinciaal verzamelpunt',
            self::AtRegionalHub => 'Aangekomen bij provinciaal verzamelpunt',
            self::Sorted => 'Klaar voor bezorging',
            self::OutForDelivery => 'Meegegeven aan chauffeur',
            self::OnTheWayToRecipient => 'Onderweg naar ontvanger',
            self::Delivered => 'Pakket afgeleverd',
            self::ReadyForBilling => 'Pakket kan gefactureerd worden',
        };
    }

    /**
     * De vijf hoofdstappen hebben ook een vast nummer in het oudere databaseschema.
     */
    public function stage(): ?int
    {
        return match ($this) {
            self::Registered => 1,
            self::AtDepot => 2,
            self::Sorted => 3,
            self::OutForDelivery => 4,
            self::Delivered => 5,
            default => null,
        };
    }

    /**
     * Ik vertaal een hoofdstap uit de database terug naar een stap voor de applicatie.
     */
    public static function fromStage(int $stage): self
    {
        return match ($stage) {
            1 => self::Registered,
            2 => self::AtDepot,
            3 => self::Sorted,
            4 => self::OutForDelivery,
            5 => self::Delivered,
        };
    }

    /**
     * Nieuwe pakketten volgen de tussenstappen. Zonder pakketdetails gebruik ik de korte route voor
     * oudere zendingen.
     */
    public function next(bool $hasDetails): ?self
    {
        if ($this === self::Delivered || $this === self::ReadyForBilling) {
            return null;
        }

        if ($hasDetails) {
            return self::from($this->value + 1);
        }

        return match ($this) {
            self::Registered => self::AtDepot,
            self::AtDepot => self::Sorted,
            self::Sorted => self::OutForDelivery,
            self::OutForDelivery => self::OnTheWayToRecipient,
            self::OnTheWayToRecipient => self::Delivered,
            default => null,
        };
    }
}
