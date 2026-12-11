@extends('layouts.app')

@section('title', 'Motion History')
@section('heading', 'Motion History')

@section('content')

<div class="bg-white rounded-xl shadow-sm p-6">
    <h3 class="text-lg font-bold mb-5">Recorded Motion Events</h3>

    @if($device && $device->motionEvents->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="border-b text-slate-500">
                    <tr>
                        <th class="py-3">Date and Time</th>
                        <th class="py-3">Motion Status</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($device->motionEvents as $event)
                        <tr class="border-b">
                            <td class="py-3">
                                {{ $event->detected_at->format('M d, Y h:i:s A') }}
                            </td>
                            <td class="py-3">
                                <span class="{{ $event->motion_detected ? 'text-green-600' : 'text-slate-500' }} font-semibold">
                                    {{ $event->motion_detected ? 'Motion Detected' : 'No Motion' }}
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-slate-500">No motion history available yet.</p>
    @endif
</div>

@endsection
