Nouveau message de contact
========================================

Nom : {!! $contactMessage->name !!}
E-mail : {!! $contactMessage->email !!}
Sujet : {!! $contactMessage->subject !!}
@if ($languageName)
Langue : {!! $languageName !!}
@endif
Reçu le : {{ $receivedAt->format('d/m/Y à H:i') }}

Message :
{!! $contactMessage->message !!}

--
Mont Passot — Nosy Be, Madagascar
