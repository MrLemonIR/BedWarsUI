<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\entity;

use pocketmine\entity\EntitySizeInfo;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;

final class Silverfish extends Minion{
    public static function getNetworkTypeId() : string{
        return EntityIds::SILVERFISH;
    }

    protected function getInitialSizeInfo() : EntitySizeInfo{
        return new EntitySizeInfo(0.3, 0.4);
    }

    public function getName() : string{
        return "Silverfish";
    }
}
