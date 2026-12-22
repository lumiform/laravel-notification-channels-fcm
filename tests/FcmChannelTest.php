<?php

namespace NotificationChannels\Fcm\Test;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Notifications\Notification;
use Kreait\Firebase\Exception\Messaging\ServerError;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Message;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use NotificationChannels\Fcm\FcmChannel;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FcmChannelTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function errorsProvider(): array
    {
        $details = [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'INTERNAL']];

        return [
            'error without details' => [['error' => ['code' => 500, 'message' => 'Internal error']], []],
            'error with details' => [['error' => ['code' => 500, 'message' => 'Internal error', 'details' => $details]], $details],
        ];
    }

    /**
     * @test
     * @dataProvider errorsProvider
     */
    public function it_logs_a_failed_send_with_the_error_details_when_present(array $errors, array $expectedDetails)
    {
        $events = Mockery::mock(Dispatcher::class);
        $events->shouldReceive('dispatch')->once();
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('info')
            ->once()
            ->with('FCM error: Internal error', ['details' => $expectedDetails, 'isTokenError' => false]);

        $channel = new class($events, $logger, (new ServerError('Internal error'))->withErrors($errors)) extends FcmChannel {
            private ServerError $failure;

            public function __construct(Dispatcher $dispatcher, LoggerInterface $logger, ServerError $failure)
            {
                parent::__construct($dispatcher, $logger);
                $this->failure = $failure;
            }

            protected function sendToFcm(Message $fcmMessage, $token)
            {
                throw $this->failure;
            }
        };
        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('routeNotificationFor')->andReturn('device-token');
        $notification = new class extends Notification {
            public function toFcm($notifiable): CloudMessage
            {
                return CloudMessage::new();
            }
        };

        $responses = $channel->send($notifiable, $notification);

        $this->assertSame([], $responses);
        $this->assertSame($expectedDetails, $channel->getErrors()[0]['details']);
    }
}
