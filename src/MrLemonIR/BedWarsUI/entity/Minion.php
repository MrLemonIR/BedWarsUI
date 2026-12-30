<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\entity;

use MrLemonIR\BedWarsUI\arena\Arena;
use pocketmine\entity\Living;
use pocketmine\entity\Location;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

abstract class Minion extends Living{
    private ?string $teamId = null;
    private float $damage = 4.0;
    private float $speed = 1.2;
    private int $lifeSeconds = 90;
    private float $followRange = 16.0;
    private int $ageSeconds = 0;
    private int $attackCooldown = 0;

    public function configureMinion(Player $owner, string $teamId, float $damage, float $speed, int $lifeSeconds, float $health, float $followRange = 16.0) : void{
        $this->teamId = $teamId;
        $this->damage = $damage;
        $this->speed = $speed;
        $this->lifeSeconds = $lifeSeconds;
        $this->followRange = $followRange;
        $this->setMaxHealth((int) $health);
        $this->setHealth($health);
        $this->setNameTag($owner->getName() . "'s " . $this->getName());
        $this->setNameTagAlwaysVisible(true);
    }

    public function getTeamId() : ?string{
        return $this->teamId;
    }

    public function getLifeSeconds() : int{
        return $this->lifeSeconds;
    }

    public function getAgeSeconds() : int{
        return $this->ageSeconds;
    }

    /**
     * Called once per second by the arena while the game is running.
     */
    public function tickMinion(Arena $arena) : void{
        if($this->closed || !$this->isAlive()){
            return;
        }
        $this->ageSeconds++;
        if($this->attackCooldown > 0){
            $this->attackCooldown--;
        }
        $teamId = $this->teamId;
        if($teamId === null){
            return;
        }
        $target = $arena->findNearestEnemyPlayer($this->getWorld(), $this->getLocation(), $teamId, $this->followRange);
        if($target === null){
            $this->motion = new \pocketmine\math\Vector3(0, $this->motion->y, 0);
            return;
        }
        $from = $this->getLocation();
        $to = $target->getLocation();
        $dx = $to->x - $from->x;
        $dz = $to->z - $from->z;
        $horizontal = sqrt($dx * $dx + $dz * $dz);
        if($horizontal > 1.6){
            $step = min($this->speed, $horizontal - 1.0);
            $nx = $from->x + ($dx / $horizontal) * $step;
            $nz = $from->z + ($dz / $horizontal) * $step;
            $ny = $from->y;
            $blockAhead = $this->getWorld()->getBlock(new \pocketmine\math\Vector3((int) floor($nx), (int) floor($ny) + 1, (int) floor($nz)));
            if($blockAhead->isSolid()){
                $ny += 1.0;
            } elseif($this->getWorld()->getBlock(new \pocketmine\math\Vector3((int) floor($nx), (int) floor($ny) - 1, (int) floor($nz)))->isSolid() === false && $horizontal > 2.0){
                $ny -= 1.0;
            }
            $this->teleport(new Location($nx, $ny, $nz, $this->getWorld(), $from->yaw, $from->pitch));
        } elseif($this->attackCooldown <= 0){
            $this->attackCooldown = 1;
            $target->attack(new EntityDamageByEntityEvent($this, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $this->damage));
        }
    }
}
