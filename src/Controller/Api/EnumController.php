<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU General Public License for more details.
 You should have received a copy of the GNU General Public License
 along with this program; if not, write to the Free Software
 Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.
 */

namespace App\Controller\Api;

use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Enums\ChannelType;
use App\Enums\VirtualChannelType;
use FOS\RestBundle\Controller\Annotations as Rest;
use Symfony\Component\HttpFoundation\Request;
use OpenApi\Spec as OAS;

class EnumController extends RestController {
    /**
     * @Rest\Get("/enum/functions")
     */
    #[OAS\Operation\Get(path: '/enum/functions', operationId: 'getFunctionsEnum', tags: ['Enums'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunction')))]
    public function getFunctionsAction(Request $request) {
        return $this->serializedView(array_values(ChannelFunction::values()), $request);
    }

    /**
     * @Rest\Get("/enum/actions")
     */
    #[OAS\Operation\Get(path: '/enum/actions', operationId: 'getActionsEnum', tags: ['Enums'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionAction')))]
    public function getActionsAction(Request $request) {
        return $this->serializedView(array_values(ChannelFunctionAction::values()), $request);
    }

    /**
     * @Rest\Get("/enum/channel-types")
     */
    #[OAS\Operation\Get(path: '/enum/channel-types', operationId: 'getChannelTypesEnum', tags: ['Enums'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelType')))]
    public function getChannelTypesAction(Request $request) {
        return $this->serializedView(array_values(ChannelType::values()), $request);
    }

    /**
     * @Rest\Get("/enum/virtual-channel-types")
     */
    #[OAS\Operation\Get(path: '/enum/virtual-channel-types', operationId: 'getVirtualChannelTypesEnum', tags: ['Enums'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/VirtualChannelType')))]
    public function getVirtualChannelTypesAction(Request $request) {
        return $this->serializedView(array_values(VirtualChannelType::toArray()), $request);
    }
}
