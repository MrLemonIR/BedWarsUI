<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\entity;

use pocketmine\entity\EntitySizeInfo;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;

final class IronGolem extends Minion{
    public static function getNetworkTypeId() : string{
        return EntityIds::IRON_GOLEM;
    }

    protected function getInitialSizeInfo() : EntitySizeInfo{
        return new EntitySizeInfo(2.7, 1.4);
    }

    public function getName() : string{
        return "Iron Golem";
    }
}
