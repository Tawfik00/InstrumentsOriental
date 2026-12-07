<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Form\RegistrationFormType;
use App\Service\EmailAlreadyUsedException;
use App\Service\RegistrationRateLimiter;
use App\Service\UserRegistration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly UserRegistration $userRegistration,
        private readonly Security $security,
        private readonly RegistrationRateLimiter $rateLimiter,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_account');
        }

        $form = $this->createForm(RegistrationFormType::class, new RegistrationData());

        // Limite de débit avant toute validation : la réponse ne dépend alors pas de l'existence de l'e-mail.
        if ($request->isMethod('POST') && !$this->rateLimiter->consume($request)) {
            $this->addFlash('error', 'Trop de tentatives d\'inscription. Veuillez réessayer plus tard.');

            return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $this->userRegistration->register($form->getData());
            } catch (EmailAlreadyUsedException) {
                // Inscription concurrente : même message neutre que la contrainte d'unicité.
                $form->get('email')->addError(new FormError('Impossible de créer un compte avec cette adresse e-mail.'));

                return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            // Connexion automatique : l'utilisateur vient de prouver son choix de mot de passe,
            // inutile de lui faire ressaisir ses identifiants (pas de vérification d'e-mail pour l'instant).
            $this->security->login($user, 'form_login', 'main');
            $this->addFlash('success', 'Bienvenue, votre compte a bien été créé.');

            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }
}
