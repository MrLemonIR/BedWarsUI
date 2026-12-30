<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\stats;

use MrLemonIR\BedWarsUI\BedWarsPlugin;
use pocketmine\utils\Config;

final class StatsManager{
    private const FIELDS = ['kills', 'final_kills', 'beds_broken', 'wins', 'losses', 'xp'];
    private Config $config;

    public function __construct(private BedWarsPlugin $plugin){
        $this->load();
    }

    public function load() : void{
        $this->config = new Config($this->plugin->getDataFolder() . 'stats.yml', Config::YAML, ['players' => []]);
    }

    public function save() : void{
        $this->config->save();
    }

    public function reload() : void{
        $this->config->reload();
    }

    /** @return array<string, int> */
    private function defaultStats() : array{
        return ['kills' => 0, 'final_kills' => 0, 'beds_broken' => 0, 'wins' => 0, 'losses' => 0, 'xp' => 0];
    }

    /** @return array<string, int> */
    public function getStats(string $player) : array{
        $key = strtolower($player);
        /** @var array<string, mixed> $players */
        $players = (array) $this->config->get('players', []);
        $raw = $players[$key] ?? [];
        $stats = $this->defaultStats();
        if(is_array($raw)){
            foreach(self::FIELDS as $field){
                if(isset($raw[$field]) && is_numeric($raw[$field])){
                    $stats[$field] = (int) $raw[$field];
                }
            }
        }
        return $stats;
    }

    /** @param array<string, int> $stats */
    private function setStats(string $player, array $stats) : void{
        $key = strtolower($player);
        /** @var array<string, mixed> $players */
        $players = (array) $this->config->get('players', []);
        $players[$key] = $stats;
        $this->config->set('players', $players);
    }

    public function add(string $player, string $field, int $amount = 1) : void{
        if(!in_array($field, self::FIELDS, true)){
            return;
        }
        $stats = $this->getStats($player);
        $stats[$field] += $amount;
        $this->setStats($player, $stats);
        $this->config->save();
    }

    public function getLevel(string $player) : int{
        $xp = $this->getStats($player)['xp'];
        return intdiv($xp, 100) + 1;
    }

    public function getXPInLevel(string $player) : int{
        return $this->getStats($player)['xp'] % 100;
    }

    public function reset(string $player) : void{
        $key = strtolower($player);
        /** @var array<string, mixed> $players */
        $players = (array) $this->config->get('players', []);
        unset($players[$key]);
        $this->config->set('players', $players);
        $this->config->save();
    }

    /** @return list<array{player: string, value: int}> */
    public function getTop(string $field, int $limit = 10) : array{
        if(!in_array($field, self::FIELDS, true)){
            return [];
        }
        /** @var array<string, mixed> $players */
        $players = (array) $this->config->get('players', []);
        $rows = [];
        foreach($players as $name => $data){
            if(!is_array($data)){
                continue;
            }
            $rows[] = ['player' => (string) $name, 'value' => (int) ($data[$field] ?? 0)];
        }
        usort($rows, static fn(array $a, array $b) : int => $b['value'] <=> $a['value']);
        return array_slice($rows, 0, $limit);
    }
}
