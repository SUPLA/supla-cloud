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

use App\Entity\EntityUtils;
use App\Entity\Main\UserIcon;
use App\Enums\ChannelFunction;
use App\EventListener\UnavailableInMaintenance;
use App\Exception\ApiException;
use App\Model\Transactional;
use App\Repository\UserIconRepository;
use App\Supla\SuplaServerAware;
use Assert\Assertion;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\EntityManagerInterface;
use Gumlet\ImageResize;
use Gumlet\ImageResizeException;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'UserIcon',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'functionId' => new OAS\Schema(type: 'integer', example: 60),
        'function' => new OAS\Schema(ref: '#/components/schemas/ChannelFunction'),
        'images' => new OAS\Schema(
            description: 'Base64-encoded images of this icon in light mode. Returned only if required by the `include` parameter '
                    . 'in the single-entity endpoint.',
            type: 'array',
            items: new OAS\Schema\Items(type: 'string')
        ),
        'imagesDark' => new OAS\Schema(
            description: 'Base64-encoded images of this icon in dark mode. Returned only if required by the `include` parameter '
                    . 'in the single-entity endpoint.',
            type: 'array',
            items: new OAS\Schema\Items(type: 'string')
        )
    ]
)]
class UserIconController extends RestController {
    use SuplaServerAware;
    use Transactional;

    /** @var UserIconRepository */
    private $userIconRepository;

    public function __construct(UserIconRepository $userIconRepository) {
        $this->userIconRepository = $userIconRepository;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        return ['images'];
    }

    #[IsGranted('ROLE_CHANNELS_RW')]
    #[Route('/user-icons', methods: ['POST'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Post(
        path: '/user-icons',
        operationId: 'createUserIcon',
        summary: 'Create a new User Icon',
        tags: ['User Icons'],
        requestBody: new OAS\RequestBody(
            required: true,
            description: 'Multipart request with files to save as a new icon. The number of images required to be sent with the request '
                . 'is determined by the chosen function identifier (it must match the `function.possibleVisualStates` count). '
                . 'Each image represents the respective visual state from `function.possibleVisualStates` array.',
            content: new OAS\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OAS\Schema(
                    properties: [
                        'function' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionEnumNames'),
                        'sourceIcon' => new OAS\Schema(type: 'integer', description: 'ID of an existing user icon to replace with these new files. Optional.'),
                        'image1' => new OAS\Schema(type: 'string', format: 'binary'),
                        'image2' => new OAS\Schema(type: 'string', format: 'binary'),
                        'image3' => new OAS\Schema(type: 'string', format: 'binary'),
                        'image4' => new OAS\Schema(type: 'string', format: 'binary'),
                        'imageDark1' => new OAS\Schema(type: 'string', format: 'binary'),
                        'imageDark2' => new OAS\Schema(type: 'string', format: 'binary'),
                        'imageDark3' => new OAS\Schema(type: 'string', format: 'binary'),
                        'imageDark4' => new OAS\Schema(type: 'string', format: 'binary')
                    ]
                )
            )
        )
    )]
    #[OAS\Response(response: '201', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/UserIcon'))]
    public function postIconAction(Request $request) {
        $files = $request->files;
        Assertion::greaterThan(count($files), 0, 'You have not uploaded any files, or the uploaded files are too big.');
        return $this->storeIcon($request, function (string $imageName) use ($files) {
            if ($files->has($imageName)) {
                return new ImageResize($files->get($imageName)->getPathName());
            }
            return null;
        });
    }

    #[IsGranted('ROLE_CHANNELS_RW')]
    #[Route('/user-icons.base64', methods: ['POST'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Post(
        path: '/user-icons.base64',
        operationId: 'createUserIconBase64',
        summary: 'Create a new User Icon sent in Base64 format.',
        tags: ['User Icons'],
        requestBody: new OAS\RequestBody(
            required: true,
            description: 'Request with Base64-encoded images to save as a new icon. The number of images required to be sent with the request '
                . 'is determined by the chosen function identifier (it must match the `function.possibleVisualStates` count). '
                . 'Each image represents the respective visual state from `function.possibleVisualStates` array.',
            content: new OAS\MediaType\Json(
                properties: [
                    'function' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionEnumNames'),
                    'sourceIcon' => new OAS\Schema(type: 'integer', description: 'ID of an existing user icon to replace with these new files. Optional.'),
                    'image1' => new OAS\Schema(type: 'string', format: 'byte'),
                    'image2' => new OAS\Schema(type: 'string', format: 'byte'),
                    'image3' => new OAS\Schema(type: 'string', format: 'byte'),
                    'image4' => new OAS\Schema(type: 'string', format: 'byte'),
                    'imageDark1' => new OAS\Schema(type: 'string', format: 'byte'),
                    'imageDark2' => new OAS\Schema(type: 'string', format: 'byte'),
                    'imageDark3' => new OAS\Schema(type: 'string', format: 'byte'),
                    'imageDark4' => new OAS\Schema(type: 'string', format: 'byte')
                ]
            )
        )
    )]
    #[OAS\Response(response: '201', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/UserIcon'))]
    public function postIconBase64Action(Request $request) {
        return $this->storeIcon($request, function (string $imageName) use ($request) {
            $image = $request->get($imageName);
            if ($image) {
                $decoded = base64_decode($image);
                if ($decoded) {
                    return ImageResize::createFromString($decoded);
                }
            }
            return null;
        });
    }

    private function adjustImageSize(ImageResize $imageFromRequest) {
        if ($imageFromRequest->getSourceHeight() !== 156 || $imageFromRequest->getSourceWidth() !== 210) {
            $imageFromRequest->resizeToHeight(156, true);
            if ($imageFromRequest->getDestWidth() > 210) {
                $imageFromRequest->crop(210, 156, true);
            }
        }
        $imageFromRequest->interlace = 0;
        return $imageFromRequest->getImageAsString(IMAGETYPE_PNG);
    }

    private function storeIcon(Request $request, callable $getImageFromRequest) {
        /** @var ChannelFunction $function */
        $function = ChannelFunction::fromString($request->get('function', ''));
        $sourceIcon = $request->get('sourceIcon');
        $icon = new UserIcon($this->getUser(), $function);
        if ($sourceIcon) {
            $sourceIcon = $this->userIconRepository->findForUser($this->getUser(), $sourceIcon);
            Assertion::eq($function->getId(), $sourceIcon->getFunction()->getId(), 'Function of the edited icons mismatch.');
        }
        $imagesCount = count($function->getPossibleVisualStates());
        for ($iconIndex = 1; $iconIndex <= $imagesCount; $iconIndex++) {
            try {
                /** @var ?ImageResize $imageFromRequest */
                $imageFromRequest = $getImageFromRequest('image' . $iconIndex);
                $imageDarkFromRequest = $getImageFromRequest('imageDark' . $iconIndex);
                if (!$sourceIcon) {
                    Assertion::notNull($imageFromRequest, "Icon for this function must consist of $imagesCount images.");
                }
                if ($imageFromRequest) {
                    $imageString = $this->adjustImageSize($imageFromRequest);
                } else {
                    $imageString = $sourceIcon->getImages()[$iconIndex - 1];
                }
                if ($imageDarkFromRequest) {
                    $imageDarkString = $this->adjustImageSize($imageDarkFromRequest);
                } elseif ($sourceIcon) {
                    $imageDarkString = $sourceIcon->getImagesDark()[$iconIndex - 1];
                } else {
                    $imageDarkString = null;
                }
            } catch (ImageResizeException $exception) {
                throw new ApiException($exception->getMessage(), 400, $exception);
            }
            $icon->setImage($imageString, $iconIndex);
            $icon->setImageDark($imageDarkString, $iconIndex);
        }
        $this->transactional(function (EntityManagerInterface $em) use ($icon, $sourceIcon) {
            $em->persist($icon);
            if ($sourceIcon) {
                foreach ($sourceIcon->getChannels() as $channel) {
                    $channel->setUserIcon($icon);
                    $em->persist($channel);
                }
                foreach ($sourceIcon->getChannelGroups() as $channelGroup) {
                    $channelGroup->setUserIcon($icon);
                    $em->persist($channelGroup);
                }
                foreach ($sourceIcon->getScenes() as $scene) {
                    $scene->setUserIcon($icon);
                    $em->persist($scene);
                }
                $em->remove($sourceIcon);
            }
        });
        return $this->view($icon, Response::HTTP_CREATED);
    }

    #[IsGranted('ROLE_CHANNELS_R')]
    #[Route('/user-icons', name: 'user_icons_list', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/user-icons', operationId: 'getUserIcons', summary: 'List User Icons', tags: ['User Icons'])]
    #[OAS\Parameter(name: 'function', in: 'query', explode: false, required: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionEnumNames')))]
    #[OAS\Parameter(name: 'ids', in: 'query', explode: false, required: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')))]
    #[OAS\Parameter(description: 'List of extra fields to include in the response.', in: 'query', name: 'include', required: false, explode: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['images'])))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/UserIcon')))]
    public function getUserIconsAction(Request $request) {
        $criteria = Criteria::create();
        if (($function = $request->get('function')) !== null) {
            $functionIds = EntityUtils::mapToIds(ChannelFunction::fromStrings(explode(',', $function)));
            $criteria->andWhere(Criteria::expr()->in('function', $functionIds));
        }
        if (($ids = $request->get('ids')) !== null) {
            $criteria->andWhere(Criteria::expr()->in('id', explode(',', $ids)));
        }
        $channels = $this->getUser()->getUserIcons()->matching($criteria);
        return $this->serializedView($channels, $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R')"), subject: 'userIcon')]
    #[Route('/user-icons/{userIcon}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/user-icons/{id}', operationId: 'getUserIcon', summary: 'Get User Icon', tags: ['User Icons'])]
    #[OAS\Parameter(name: 'id', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'List of extra fields to include in the response.', in: 'query', name: 'include', required: false, explode: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['images'])))]
    #[OAS\Response(response: '200', description: 'User Icon image', content: new OAS\MediaType\Json(ref: '#/components/schemas/UserIcon'))]
    public function getUserIconAction(Request $request, UserIcon $userIcon) {
        return $this->serializedView($userIcon, $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_FILES')"), subject: 'userIcon')]
    #[Cache(maxage: 86400, smaxage: 86400)]
    #[Route('/user-icons/{userIcon}/{imageIndex}', methods: ['GET'])]
    #[OAS\Operation\Get(
        path: '/user-icons/{id}/{imageIndex}',
        operationId: 'getUserIconImage',
        summary: 'Get User Icon image at specified index',
        tags: ['User Icons'],
        responses: [new OAS\Response(response: '200', description: 'User Icon image', content: new OAS\MediaType(mediaType: 'image/*', schema: new OAS\Schema(type: 'string', format: 'binary')))]
    )]
    #[OAS\Parameter(name: 'id', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'imageIndex', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'dark', in: 'query', required: false, schema: new OAS\Schema(type: 'boolean'))]
    public function getUserIconImageAction(Request $request, UserIcon $userIcon, int $imageIndex) {
        if ($request->query->get('dark')) {
            $images = $userIcon->getImagesDark();
        } else {
            $images = $userIcon->getImages();
        }
        if (isset($images[$imageIndex])) {
            return new Response($images[$imageIndex], Response::HTTP_OK, ['Content-Type' => 'image/png']);
        } else {
            throw new NotFoundHttpException();
        }
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW')"), subject: 'userIcon')]
    #[Route('/user-icons/{userIcon}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/user-icons/{id}', operationId: 'deleteUserIcon', summary: 'Delete the User Icon', tags: ['User Icons'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '204', description: 'Success')]
    public function deleteUserIconAction(UserIcon $userIcon) {
        return $this->transactional(function (EntityManagerInterface $em) use ($userIcon) {
            foreach ($userIcon->getChannels() as $channel) {
                $channel->setUserIcon(null);
                $channel->setAltIcon(0);
                $em->persist($channel);
            }
            $em->remove($userIcon);
            return new Response('', Response::HTTP_NO_CONTENT);
        });
    }
}
