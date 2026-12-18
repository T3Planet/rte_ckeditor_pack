<?php

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\ElementBrowserController;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class SelectImageController extends ElementBrowserController
{
    /**
     * @var ResourceFactory
     */
    private ResourceFactory $resourceFactory;

    /**
     * Forward to infoAction if wanted
     *
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    public function mainAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        $queryParams = $request->getQueryParams();
        $isInfoAction = ($queryParams['action'] ?? null) === 'info';

        if (!$isInfoAction) {
            $rawBparams = $queryParams['bparams'] ?? '';
            $bparams    = explode('|', is_string($rawBparams) ? $rawBparams : '');

            if (isset($bparams[3]) && ($bparams[3] === '')) {
                $bparams[3] = $GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext'];
                $queryParams['bparams'] = implode('|', $bparams);
            }
        }

        $request = $request->withQueryParams($queryParams);

        return $isInfoAction ? $this->infoAction($request) : parent::mainAction($request);
    }

    /**
     * Retrieve image info
     *
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    public function infoAction(ServerRequestInterface $request): ResponseInterface
    {
        $id              = $request->getQueryParams()['fileId'];
        $table           = $request->getQueryParams()['table'];
        $params          = $request->getQueryParams()['P'] ?? [];
        $params['table'] = $table;

        if (!$id || !is_numeric($id)) {
            header(HttpUtility::HTTP_STATUS_412);
            die;
        }

        $file          = $this->getImage((int)$id);
        $processedFile = $this->processImage($file, $params);

        return new JsonResponse([
            'uid'       => $file->getUid(),
            'alt'       => $file->getProperty('alternative') ?? '',
            'title'     => $file->getProperty('title') ?? '',
            'width'     => $file->getProperty('width'),
            'height'    => $file->getProperty('height'),
            'url'       => $file->getPublicUrl(),
            'processed' => [
                'width'  => $processedFile->getProperty('width'),
                'height' => $processedFile->getProperty('height'),
                'url'    => $processedFile->getPublicUrl(),
            ],
            'lang'      => [
                'override'          => LocalizationUtility::translate(
                    'LLL:EXT:core/Resources/Private/Language/'
                    . 'locallang_core.xlf:labels.placeholder.override'
                ),
                'overrideNoDefault' => LocalizationUtility::translate(
                    'LLL:EXT:core/Resources/Private/Language/'
                    . 'locallang_core.xlf:labels.placeholder.override_not_available'
                ),
                'cssClass'          => LocalizationUtility::translate(
                    'LLL:EXT:rte_ckeditor_pack/Resources/Private/Language/'
                    . 'locallang_be.xlf:labels.ckeditor.cssclass'
                ),
                'zoom'              => LocalizationUtility::translate(
                    'LLL:EXT:frontend/Resources/Private/Language/'
                    . 'locallang_ttc.xlf:image_zoom_formlabel'
                ),
            ],
        ]);
    }

    /**
     * Get the original image.
     *
     * @param int $id The uid of the file to instantiate
     *
     * @return File
     */
    protected function getImage(int $id): File
    {
        try {
            $file = $this->resourceFactory->getFileObject($id);

            if ($file->isDeleted() || $file->isMissing()) {
                $file = null;
            } elseif (!$this->backendUserCanReadFile($file)) {
                $file = null;
            }
        } catch (\Exception) {
            $file = null;
        }

        if ($file === null) {
            header(HttpUtility::HTTP_STATUS_404);
            die;
        }

        return $file;
    }

    private function backendUserCanReadFile(File $file): bool
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if ($backendUser === null) {
            return false;
        }

        try {
            return $file->getStorage()->checkFileActionPermission('read', $file);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Get the processed image.
     *
     * @param File     $file   The original image file
     * @param string[] $params The parameters used to process the image
     *
     * @return ProcessedFile
     */
    protected function processImage(File $file, array $params): ProcessedFile
    {
        $width = min(1920, (int)($params['width'] ?? $file->getProperty('width')));
        $height = min(9999, (int)($params['height'] ?? $file->getProperty('height')));

        return $file->process(
            ProcessedFile::CONTEXT_IMAGECROPSCALEMASK,
            [
                'width'  => $width,
                'height' => $height,
            ],
        );
    }
}
