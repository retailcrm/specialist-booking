<?php

namespace App\Tests\Tests\Service;

use App\Service\CustomFieldManager;
use PHPUnit\Framework\TestCase;
use RetailCrm\Api\Client;
use RetailCrm\Api\Exception\Api\ApiErrorException;
use RetailCrm\Api\Exception\Api\NotFoundException;
use RetailCrm\Api\Model\Response\CustomFields\CustomDictionaryCreateResponse;
use RetailCrm\Api\Model\Response\CustomFields\CustomFieldsCreateResponse;
use RetailCrm\Api\Model\Response\ErrorResponse;
use RetailCrm\Api\ResourceGroup\CustomFields;
use Symfony\Contracts\Translation\TranslatorInterface;

class CustomFieldManagerTest extends TestCase
{
    public function testCreatesMissingDictionaryAndFieldsForNotFoundException(): void
    {
        $notFound = new NotFoundException($this->errorResponse('Not found'), 404);
        $customFields = $this->createMock(CustomFields::class);
        $client = $this->createMock(Client::class);
        $client->customFields = $customFields;
        $createdFieldCodes = [];

        $customFields
            ->expects($this->once())
            ->method('dictionariesGet')
            ->with(CustomFieldManager::CUSTOM_FIELD_SPECIALIST_CODE)
            ->willThrowException($notFound)
        ;
        $customFields
            ->expects($this->once())
            ->method('dictionariesCreate')
            ->willReturnCallback(function ($request): CustomDictionaryCreateResponse {
                self::assertSame(CustomFieldManager::CUSTOM_FIELD_SPECIALIST_CODE, $request->customDictionary->code);

                return new CustomDictionaryCreateResponse();
            })
        ;
        $customFields
            ->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(function (string $entity, string $code) use ($notFound): void {
                self::assertSame('order', $entity);
                self::assertContains($code, [
                    CustomFieldManager::CUSTOM_FIELD_SPECIALIST_CODE,
                    CustomFieldManager::CUSTOM_FIELD_DATETIME_CODE,
                ]);

                throw $notFound;
            })
        ;
        $customFields
            ->expects($this->exactly(2))
            ->method('create')
            ->willReturnCallback(function (string $entity, $request) use (&$createdFieldCodes): CustomFieldsCreateResponse {
                self::assertSame('order', $entity);
                $createdFieldCodes[] = $request->customField->code;

                return new CustomFieldsCreateResponse();
            })
        ;

        $manager = new CustomFieldManager($this->translator());
        $manager->ensureCustomFields($client);

        $this->assertSame([
            CustomFieldManager::CUSTOM_FIELD_SPECIALIST_CODE,
            CustomFieldManager::CUSTOM_FIELD_DATETIME_CODE,
        ], $createdFieldCodes);
    }

    public function testDoesNotTreatGenericApiErrorWithStatus404AsNotFound(): void
    {
        $customFields = $this->createMock(CustomFields::class);
        $client = $this->createMock(Client::class);
        $client->customFields = $customFields;

        $customFields
            ->expects($this->once())
            ->method('dictionariesGet')
            ->willThrowException(new ApiErrorException($this->errorResponse('Unexpected error'), 404))
        ;
        $customFields->expects($this->never())->method('dictionariesCreate');

        $this->expectException(ApiErrorException::class);

        (new CustomFieldManager($this->translator()))->ensureCustomFields($client);
    }

    private function translator(): TranslatorInterface
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnCallback(static fn (string $id): string => $id)
        ;

        return $translator;
    }

    private function errorResponse(string $message): ErrorResponse
    {
        $response = new ErrorResponse();
        $response->errorMsg = $message;

        return $response;
    }
}
