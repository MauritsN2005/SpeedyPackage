<?php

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
    case Delivered = 11;

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Pakket aangemeld',
            self::Packing => 'Wordt ingepakt',
            self::ReadyForPickup => 'Klaar voor ophalen',
            self::PickedUp => 'Opgehaald door de koerier',
            self::AtDepot => 'Ontvangen in het distributiecentrum',
            self::Sorting => 'Wordt gesorteerd',
            self::ProvincialTransport => 'In transport naar de provincie',
            self::AtRegionalHub => 'Aangekomen bij het provinciale verzamelpunt',
            self::Sorted => 'Gesorteerd en klaar voor bezorging',
            self::OutForDelivery => 'Onderweg met de koerier',
            self::Delivered => 'Afgeleverd',
        };
    }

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
}
