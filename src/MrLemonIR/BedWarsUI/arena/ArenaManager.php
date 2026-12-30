<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\arena;

use MrLemonIR\BedWarsUI\BedWarsPlugin;
use pocketmine\player\Player;
use pocketmine\utils\Config;

final class ArenaManager{
    private Config $config;
    /** @var array<string, Arena> */
    private array $arenas = [];

    public function __construct(private BedWarsPlugin $plugin){
        $this->load();
    }

    public function load() : void{
        $this->config = new Config($this->plugin->getDataFolder() . 'arenas.yml', Config::YAML, ['arenas' => []]);
        $this->arenas = [];
        /** @var array<string, mixed> $raw */
        $raw = (array) $this->config->get('arenas', []);
        foreach($raw as $name => $data){
            if(is_array($data)){
                $arena = Arena::fromArray((string) $name, $data, $this->plugin);
                $this->arenas[$arena->getName()] = $arena;
            }
        }
    }

    public function reload() : void{
        $this->load();
    }

    public function saveAll() : void{
        $out = [];
        foreach($this->arenas as $arena){
            $out[$arena->getName()] = $arena->toArray();
        }
        $this->config->set('arenas', $out);
        $this->config->save();
    }

    /** @return array<string, Arena> */
    public function getArenas() : array{
        return $this->arenas;
    }

    public function getArena(string $name) : ?Arena{
        foreach($this->arenas as $arena){
            if(strcasecmp($arena->getName(), $name) === 0){
                return $arena;
            }
        }
        return null;
    }

    public function createArena(string $name, string $world, string $mode, int $teamCount) : ?Arena{
        if($this->getArena($name) !== null || $this->plugin->getServer()->getWorldManager()->getWorldByName($world) === null){
            return null;
        }
        $config = $this->plugin->getConfig();
        $arena = new Arena($name, $world, $this->plugin);
        $arena->setMode($mode);
        $arena->setTeamCount($teamCount);
        $arena->setCountdown((int) $config->get('game.default-countdown', 30));
        $arena->setRespawnTime((int) $config->get('game.default-respawn', 5));
        $arena->setGameDuration((int) $config->get('game.default-game-duration', 600));
        $arena->setSuddenDeath((int) $config->get('game.default-sudden-death', 300));
        $this->arenas[$arena->getName()] = $arena;
        $this->saveAll();
        return $arena;
    }

    public function deleteArena(string $name) : bool{
        $arena = $this->getArena($name);
        if($arena === null){
            return false;
        }
        if($arena->isRunning()){
            $arena->forceStop();
        }
        unset($this->arenas[$arena->getName()]);
        $this->saveAll();
        return true;
    }

    public function getArenaOf(Player $player) : ?Arena{
        foreach($this->arenas as $arena){
            if($arena->hasPlayer($player)){
                return $arena;
            }
        }
        return null;
    }

    public function getJoinableArena(Player $player) : ?Arena{
        $best = null;
        foreach($this->arenas as $arena){
            if(!$arena->isEnabled() || !$arena->isReady() || !$arena->isWaiting()){
                continue;
            }
            if($arena->isFull()){
                continue;
            }
            if($arena->hasPlayer($player)){
                return $arena;
            }
            if($best === null || $arena->getPlayerCount() > $best->getPlayerCount()){
                $best = $arena;
            }
        }
        return $best;
    }
}
