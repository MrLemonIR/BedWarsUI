<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\arena;

use pocketmine\math\Vector3;

final class Team{
    /** @var list<string> */
    private array $players = [];
    private bool $bedAlive = true;
    private int $upgradeSharpness = 0;
    private int $upgradeProtection = 0;
    private int $upgradeForge = 0;
    private bool $trapActive = false;
    private bool $trapTriggered = false;

    public function __construct(
        private string $id,
        private string $name,
        private string $color
    ){}

    public function getId() : string{ return $this->id; }
    public function getName() : string{ return $this->name; }
    public function setName(string $name) : void{ $this->name = $name; }
    public function getColor() : string{ return $this->color; }
    public function setColor(string $color) : void{ $this->color = $color; }

    /** @return list<string> */
    public function getPlayers() : array{ return $this->players; }
    public function addPlayer(string $player)
    : void{
        $player = strtolower($player);
        if(!in_array($player, $this->players, true)){
            $this->players[] = $player;
        }
    }
    public function removePlayer(string $player) : void{
        $player = strtolower($player);
        $index = array_search($player, $this->players, true);
        if($index !== false){
            array_splice($this->players, $index, 1);
        }
    }
    public function hasPlayer(string $player) : bool{
        return in_array(strtolower($player), $this->players, true);
    }
    public function getPlayerCount() : int{ return count($this->players); }

    public function isBedAlive() : bool{ return $this->bedAlive; }
    public function setBedAlive(bool $alive) : void{ $this->bedAlive = $alive; }

    public function getUpgradeSharpness() : int{ return $this->upgradeSharpness; }
    public function setUpgradeSharpness(int $level) : void{ $this->upgradeSharpness = $level; }
    public function getUpgradeProtection() : int{ return $this->upgradeProtection; }
    public function setUpgradeProtection(int $level) : void{ $this->upgradeProtection = $level; }
    public function getUpgradeForge() : int{ return $this->upgradeForge; }
    public function setUpgradeForge(int $level) : void{ $this->upgradeForge = $level; }
    public function isTrapActive() : bool{ return $this->trapActive; }
    public function setTrapActive(bool $active) : void{ $this->trapActive = $active; }
    public function isTrapTriggered() : bool{ return $this->trapTriggered; }
    public function setTrapTriggered(bool $triggered) : void{ $this->trapTriggered = $triggered; }

    public function reset() : void{
        $this->players = [];
        $this->bedAlive = true;
        $this->upgradeSharpness = 0;
        $this->upgradeProtection = 0;
        $this->upgradeForge = 0;
        $this->trapActive = false;
        $this->trapTriggered = false;
    }

    /** @return array<string, mixed> */
    public function toArray() : array{
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color,
        ];
    }
}
