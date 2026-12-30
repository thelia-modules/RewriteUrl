<?php

namespace RewriteUrl\Controller\Admin;

use Exception;
use Propel\Runtime\Exception\PropelException;
use RewriteUrl\Form\UpdateRewriteUrlForm;
use RewriteUrl\Model\RewriteurlErrorUrlQuery;
use RewriteUrl\Model\RewriteurlErrorUrlReferer;
use RewriteUrl\Model\RewriteurlErrorUrlRefererQuery;
use RewriteUrl\Model\RewriteurlRule;
use RewriteUrl\Model\RewriteurlRuleQuery;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Controller\Admin\BaseAdminController;
use Thelia\Core\HttpFoundation\JsonResponse;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Core\Template\ParserContext;
use Thelia\Form\Exception\FormValidationException;
use Thelia\Tools\TokenProvider;
use Thelia\Tools\URL;

#[Route('/admin/module/RewriteUrl/manageErrorUrl', name: 'admin_rewrite_url_manage_error_url_')]
class ManageErrorUrlController extends BaseAdminController
{
    #[Route('', name: 'show', methods: ['GET'])]
    public function manageErrorUrl(Request $request): Response|RedirectResponse
    {
        if (null !== $response = $this->checkAuth([AdminResources::MODULE], 'RewriteUrl', AccessManager::VIEW)) {
            return $response;
        }

        $search = $request->query->get('search');
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = 20;

        $query = RewriteurlErrorUrlQuery::create()->orderByUpdatedAt();

        if (!empty($search)) {
            $query
                ->filterByUrlSource('%' . $search . '%', \Propel\Runtime\ActiveQuery\Criteria::LIKE)
                ->_or()
                ->filterByUserAgent('%' . $search . '%', \Propel\Runtime\ActiveQuery\Criteria::LIKE);
        }

        $total = (clone $query)->count();

        $errorUrls = [];
        $rows = $query
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->find();

        foreach ($rows as $errorUrl) {
            $rule = $errorUrl->getRewriteUrlRule();
            $errorUrls[] = [
                'ID' => $errorUrl->getId(),
                'URL_SOURCE' => $errorUrl->getUrlSource(),
                'URL' => $this->shopUrl((string) $errorUrl->getUrlSource()),
                'USER_AGENT' => $errorUrl->getUserAgent(),
                'COUNT' => $errorUrl->getCount(),
                'UPDATED_AT' => $errorUrl->getUpdatedAt(),
                'REDIRECT' => $rule !== null ? $rule->getRedirectUrl() : '',
            ];
        }

        return $this->render('manage-errors-url', [
            'errorUrls' => $errorUrls,
            'search' => $search,
            'page' => $page,
            'pageCount' => (int) ceil(max(1, $total) / $limit),
            'updateForm' => $this->createForm(UpdateRewriteUrlForm::getName())->getForm()->createView(),
        ]);
    }

    /**
     * The page of the shop at a recorded path. The path follows the address of the shop as it was requested,
     * so it is always read as a path, whatever it starts with.
     */
    private function shopUrl(string $path): string
    {
        $path = str_starts_with($path, '/') ? substr($path, 1) : $path;

        return rtrim((string) URL::getInstance()?->absoluteUrl('/'), '/').'/'.$path;
    }

    #[Route('/update/{id}', name: 'update', methods: ['POST'])]
    public function updateRewriteUrl(ParserContext $parserContext, $id): Response|RedirectResponse
    {
        if (null !== $response = $this->checkAuth([AdminResources::MODULE], 'RewriteUrl', AccessManager::UPDATE)) {
            return $response;
        }

        $form = $this->createForm(UpdateRewriteUrlForm::getName());

        try {
            $data = $this->validateForm($form)->getData();

            if (null === $rewriteURLErrorUrl = RewriteurlErrorUrlQuery::create()->findOneById($id)) {
                throw new PropelException("Rewrite url with id $id not found");
            }

            if (null === $rewriteUrlRule = $rewriteURLErrorUrl->getRewriteUrlRule()) {
                $rewriteUrlRule = new RewriteurlRule();
            }

            $rewriteUrlRule
                ->setRuleType(RewriteurlRule::TYPE_TEXT)
                ->setValue($rewriteURLErrorUrl->getUrlSource())
                ->setOnly404(1)
                ->setRedirectUrl($data['rewritten_url'])
                ->save()
            ;

            $rewriteURLErrorUrl
                ->setRewriteurlRuleId($rewriteUrlRule->getId())
                ->save()
            ;

            return $this->generateSuccessRedirect($form);
        } catch (FormValidationException $e) {
            $error_message = $this->createStandardFormValidationErrorMessage($e);
        } catch (Exception $e) {
            $error_message = $e->getMessage();
        }

        $form->setErrorMessage($error_message);

        $parserContext
            ->addForm($form)
            ->setGeneralError($error_message);

        return $this->generateErrorRedirect($form);
    }

    #[Route('/delete/{id}', name: 'delete', methods: ['POST'])]
    public function deleteErrorUrl(Request $request, TokenProvider $tokenProvider, $id): JsonResponse
    {
        if (null !== $this->checkAuth([AdminResources::MODULE], 'RewriteUrl', AccessManager::DELETE)) {
            return new JsonResponse(['success' => false], Response::HTTP_FORBIDDEN);
        }

        $tokenProvider->checkToken((string) $request->request->get('_token', ''));

        try {
            RewriteurlErrorUrlQuery::create()->filterById($id)->delete();
        } catch (PropelException) {
            return new JsonResponse(['success' => false]);
        }

        return new JsonResponse(['success' => true]);
    }

    /**
     * @throws PropelException
     */
    #[Route('/delete', name: 'delete_all', methods: ['POST'])]
    public function deleteAllErrorUrl(Request $request, TokenProvider $tokenProvider): Response|RedirectResponse
    {
        if (null !== $response = $this->checkAuth([AdminResources::MODULE], 'RewriteUrl', AccessManager::DELETE)) {
            return $response;
        }

        $tokenProvider->checkToken((string) $request->request->get('_token', ''));

        RewriteurlErrorUrlQuery::create()->deleteAll();

        return $this->generateRedirect('/admin/module/RewriteUrl/manageErrorUrl');
    }

    /**
     * @throws PropelException
     */
    #[Route('/referer/{id}', name: 'get_referer')]
    public function getReferer($id): JsonResponse
    {
        if (null !== $this->checkAuth([AdminResources::MODULE], 'RewriteUrl', AccessManager::VIEW)) {
            return new JsonResponse(['success' => false], Response::HTTP_FORBIDDEN);
        }

        $referees = RewriteurlErrorUrlRefererQuery::create()->filterByRewriteurlErrorUrlId($id)->find();

        $result = array_map(function (RewriteurlErrorUrlReferer $referer){
            return $referer->getReferer();
        }, $referees->getData());

        return new JsonResponse(['referer' => $result]);
    }

    #[Route('/search', name: 'search_url')]
    public function search(Request $request): Response|RedirectResponse
    {
        if (null !== $response = $this->checkAuth([AdminResources::MODULE], 'RewriteUrl', AccessManager::VIEW)) {
            return $response;
        }

        $successUrl = (string) $request->attributes->get('success_url', $request->query->get('success_url', $request->request->get('success_url', '')));
        $searchTerm = $request->attributes->get('search_term', $request->query->get('search_term', $request->request->get('search_term')));

        if (!$this->isLocalUrl($successUrl, $request->getHost())) {
            $successUrl = '/admin/module/RewriteUrl/manageErrorUrl';
        }

        return $this->generateRedirect(URL::getInstance()?->absoluteUrl($successUrl, ['search' => $searchTerm]));
    }

    /**
     * The search form sends the page to come back to: only a path of this site, or an
     * http(s) URL on the host being browsed, is followed. A browser drops tabs and
     * newlines from a URL before reading it (`http\t://host` becomes `http://host`),
     * so a URL holding any control character is never followed.
     */
    private function isLocalUrl(string $url, string $currentHost): bool
    {
        if (1 === preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

        $url = trim($url);

        if ('' === $url || str_starts_with($url, '//') || str_contains($url, '\\')) {
            return false;
        }

        if (preg_match('#^https?://#i', $url)) {
            $host = parse_url($url, \PHP_URL_HOST);

            return \is_string($host) && '' !== $host && 0 === strcasecmp($host, $currentHost);
        }

        return 1 !== preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url);
    }
}