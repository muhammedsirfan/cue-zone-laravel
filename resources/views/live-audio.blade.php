        let active = null;
        const start = byId('start'), end = byId('end'), mute = byId('mute');
        if (!navigator.mediaDevices?.getUserMedia || !window.AudioContext) byId('voice').hidden = true;
        function stop(session, message) {
            if (!session || session !== active) return;
            active = null;
            clearInterval(session.timer);
            session.stream?.getTracks().forEach(track => track.stop());
            session.socket?.close();
            session.processor?.disconnect();
            session.context.close().catch(() => {});
            if (session.call) send('end', {call:session.call}).catch(() => {});
            start.hidden = start.disabled = false;
            mute.hidden = end.hidden = true;
            mute.textContent = 'Mute';
            byId('timer').textContent = '';
            notice.textContent = message;
        }
        function play(session, encoded) {
            const bytes = Uint8Array.from(atob(encoded), c => c.charCodeAt(0));
            const samples = new Int16Array(bytes.buffer);
            const ctx = session.context;
            const buffer = ctx.createBuffer(1, samples.length, 24000);
            const channel = buffer.getChannelData(0);
            for (let i=0; i<samples.length; i++) channel[i] = samples[i] / 32768;
            const source = ctx.createBufferSource();
            source.buffer = buffer;
            source.connect(ctx.destination);
            session.next = Math.max(ctx.currentTime, session.next);
            source.start(session.next);
            session.next += buffer.duration;
            session.playing.add(source);
            source.onended = () => session.playing.delete(source);
        }
        start.onclick = async () => {
            if (active) return;
            const session = {context:new AudioContext(), playing:new Set(), next:0};
            active = session;
            start.disabled = true;
            notice.textContent = 'Connecting...';
            try {
                await session.context.resume();
                session.stream = await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true}});
                if (session !== active) {
                    session.stream.getTracks().forEach(track => track.stop());
                    return;
                }
                const details = await send('start');
                if (session !== active) {
                    await send('end', {call:details.call});
                    return;
                }
                session.call = details.call;
                start.hidden = true;
                mute.hidden = end.hidden = false;
                const deadline = Date.now() + details.seconds * 1000;
                session.timer = setInterval(() => {
                    const left = Math.ceil((deadline - Date.now()) / 1000);
                    if (left <= 0) return stop(session, 'Call time reached.');
                    byId('timer').textContent = left + ' seconds remaining';
                }, 500);
                const socket = new WebSocket('wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token=' + encodeURIComponent(details.access));
                session.socket = socket;
                socket.binaryType = 'arraybuffer';
                const transmit = data => socket.send(JSON.stringify(data));
                socket.onopen = () => transmit({setup:{model:'models/' + details.model}});
                socket.onclose = () => stop(session, 'Call ended. ');
                socket.onerror = () => stop(session, 'Unable to connect. Please use the form.');
                socket.onmessage = event => {
                    if (active !== session) return;
                    try {
                        const message = JSON.parse(typeof event.data === 'string' ? event.data : new TextDecoder().decode(event.data));
                        if (message.setupComplete) {
                            notice.textContent = 'Connected to AI assistant';
                            transmit({clientContent:{turns:[{role:'user',parts:[{text:'Introduce yourself as AI in my chosen language.'}]}],turnComplete:true}});
                            const ctx = session.context;
                            const input = ctx.createMediaStreamSource(session.stream);
                            const processor = ctx.createScriptProcessor(4096,1,1);
                            session.processor = processor;
                            input.connect(processor);
                            processor.connect(ctx.destination);
                            processor.onaudioprocess = audio => {
                                if (socket.readyState !== WebSocket.OPEN || session.muted || socket.bufferedAmount > 100000) return;
                                const source = audio.inputBuffer.getChannelData(0);
                                const ratio = ctx.sampleRate / 16000;
                                const pcm = new Int16Array(Math.floor(source.length / ratio));
                                for (let i=0; i<pcm.length; i++) {
                                    pcm[i] = Math.max(-1, Math.min(1, source[Math.floor(i*ratio)])) * 32767;
                                }
                                const data = btoa(String.fromCharCode(...new Uint8Array(pcm.buffer)));
                                transmit({realtimeInput:{audio:{mimeType:'audio/pcm;rate=16000',data}}});
                            };
                        }
                        @if($bookingMode ?? false)
                        if (message.toolCall?.functionCalls) {
                            const functionResponses = [];
                            for (const call of message.toolCall.functionCalls) {
                                if (call.name !== 'draft_request') continue;
                                for (const key of ['name','phone','email','address','problem']) {
                                    const value = call.args?.[key];
                                    if (typeof value === 'string' && value.trim()) {
                                        form.elements.namedItem(key).value = value.trim();
                                    }
                                }
                                functionResponses.push({id:call.id, name:call.name, response:{drafted:true}});
                            }
                            transmit({toolResponse:{functionResponses}});
                            notice.textContent = 'Review the details before sending your request.';
                        }
                        @endif
                        const content = message.serverContent;
                        if (content?.interrupted) {
                            for (const source of session.playing) source.stop();
                            session.next = 0;
                        }
                        for (const part of content?.modelTurn?.parts ?? []) {
                            if (part.inlineData?.data) play(session, part.inlineData.data);
                        }
                        caption('You', content?.inputTranscription?.text);
                        caption('AI', content?.outputTranscription?.text);
                    } catch {
                        stop(session, 'Audio unavailable. Please use the form.');
                    }
                };
            } catch {
                stop(session, 'Voice unavailable. Please use the form.');
            }
        };
        mute.onclick = () => {
            if (!active) return;
            active.muted = !active.muted;
            active.stream.getAudioTracks().forEach(track => track.enabled = !active.muted);
            mute.textContent = active.muted ? 'Unmute' : 'Mute';
        };
        end.onclick = () => stop(active, 'Call ended.');
        language.onchange = () => stop(active, 'Start a new call in the selected language.');
        window.addEventListener('pagehide', () => stop(active, 'Call ended.'));
