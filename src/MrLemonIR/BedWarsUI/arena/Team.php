<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\arena;

use pocketmine\block\utils\DyeColor;
use pocketmine\entity\Location;
use pocketmine\math\Vector3;

final class Team{
    /** @var array<string, true> */
    public array $members = [];

    public bool $bedAlive = true;
    public int $sharpness = 0;
    public int $protection = 0;
    public int $forgeLevel = 0;
    public bool $trap = false;

    public function __construct(
        public readonly string $id,
        public string $name,
        public string $color,
        public ?Location $spawn = null,
        public ?Vector3 $bed = null,
        public ?Location $forge = null
    ){}

    public static function colorByName(string $name) : DyeColor{
        return match(strtolower($name)){
            'red' => DyeColor::RED(),
            'blue' => DyeColor::BLUE(),
            'green', 'lime' => DyeColor::LIME(),
            'yellow' => DyeColor::YELLOW(),
            'aqua', 'light_blue' => DyeColor::LIGHT_BLUE(),
            'white' => DyeColor::WHITE(),
            'pink' => DyeColor::PINK(),
            'purple' => DyeColor::PURPLE(),
            'orange' => DyeColor::ORANGE(),
            'cyan' => DyeColor::CYAN(),
            'magenta' => DyeColor::MAGENTA(),
            'gray' => DyeColor::GRAY(),
            'black' => DyeColor::BLACK(),
            'brown' => DyeColor::BROWN(),
            default => DyeColor::WHITE(),
        };
    }

    /** @return string[] */
    public static function colorNames() : array{
        return ['red', 'blue', 'green', 'yellow', 'aqua', 'white', 'pink', 'purple', 'orange', 'cyan', 'magenta', 'gray', 'black', 'brown'];
    }

    public function getDyeColor() : DyeColor{
        return self::colorByName($this->color);
    }

    public function getMemberCount() : int{
        return count($this->members);
    }

    public function resetRuntime() : void{
        $this->bedAlive = true;
        $this->sharpness = 0;
        $this->protection = 0;
        $this->forgeLevel = 0;
        $this->trap = false;
        $this->members = [];
    }

    /** @return array<string, mixed> */
    public function toArray() : array{
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color,
            'spawn' => $this->spawn === null ? null : Arena::encodeLocation($this->spawn),
            'bed' => $this->bed === null ? null : Arena::encodeVector($this->bed),
            'forge' => $this->forge === null ? null : Arena::encodeLocation($this->forge),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, Arena $arena) : self{
        $id = is_string($data['id'] ?? null) ? $data['id'] : 't1';
        $name = is_string($data['name'] ?? null) ? $data['name'] : ucfirst($id);
        $color = is_string($data['color'] ?? null) ? $data['color'] : 'white';
        $spawn = is_array($data['spawn'] ?? null) ? Arena::decodeLocation($arena->getPlugin(), $data['spawn']) : null;
        $bed = is_array($data['bed'] ?? null) ? Arena::decodeVector($data['bed']) : null;
        $forge = is_array($data['forge'] ?? null) ? Arena::decodeLocation($arena->getPlugin(), $data['forge']) : null;
        return new self($id, $name, $color, $spawn, $bed, $forge);
    }
}
