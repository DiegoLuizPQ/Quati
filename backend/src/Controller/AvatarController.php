<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\User;
use App\Service\{AccountService,AvatarService,AbuseLimiter};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;

final class AvatarController extends AbstractController
{
    public function __construct(private AvatarService $avatars, private AccountService $accounts, private AbuseLimiter $limiter, private LoggerInterface $logger)
    {
    }

    #[Route('/conta/foto', methods:['GET','POST'])]
    public function photo(Request $r): Response
    {
        $u = $this->getUser();
        if (!$u instanceof User) {
            throw $this->createAccessDeniedException();
        }
        if ($r->isMethod('GET')) {
            $image = $this->avatars->read($u->id);
            if ($image === null) {
                throw $this->createNotFoundException();
            }
            return new Response($image, 200, ['Content-Type' => 'image/jpeg','Content-Disposition' => 'inline; filename="foto-perfil.jpg"','Cross-Origin-Resource-Policy' => 'same-origin']);
        }
        if (!$this->isCsrfTokenValid('account', $r->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->limiter->check('avatar', $r->getClientIp() ?? '', $u->id, 20);
        try {
            $action = $r->request->get('action', 'save');
            if ($action === 'remove') {
                $this->avatars->remove($u->id);
                $this->accounts->audit($u->id, 'profile.photo_removed');
                $this->addFlash('success', 'Foto removida.');
            } elseif ($action === 'save') {
                $file = $r->files->get('photo');
                if (!$file instanceof UploadedFile) {
                    throw new \InvalidArgumentException('Escolha uma foto de até 4 MB.');
                }
                $numbers = [];
                foreach (['crop_x' => 0.5,'crop_y' => 0.5,'zoom' => 1,'rotation' => 0] as $key => $default) {
                    $value = $r->request->get($key, (string)$default);
                    if (!is_scalar($value) || !is_numeric($value)) {
                        throw new \InvalidArgumentException('O ajuste da foto é inválido.');
                    }
                    $numbers[$key] = (float)$value;
                }
                if ($numbers['rotation'] !== (float)(int)$numbers['rotation']) {
                    throw new \InvalidArgumentException('O ajuste da foto é inválido.');
                }
                $this->avatars->save($u->id, $file, $numbers['crop_x'], $numbers['crop_y'], $numbers['zoom'], (int)$numbers['rotation']);
                $this->accounts->audit($u->id, 'profile.photo_updated');
                $this->addFlash('success', 'Foto atualizada.');
            } else {
                throw new \InvalidArgumentException('Ação inválida.');
            }
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (\RuntimeException) {
            $this->logger->error('Falha ao guardar ou remover foto de perfil.');
            $this->addFlash('error', 'Não foi possível salvar a alteração. Tente novamente.');
        }
        return $this->redirect('/conta?secao=perfil');
    }
}
