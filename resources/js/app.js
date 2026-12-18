import ApexCharts from 'apexcharts';

window.ApexCharts = ApexCharts;

function loadAgentChat() {
    if (!document.querySelector('[data-agent-chat]')) return;

    import('./agent-chat.js').then(({ startAgentChat }) => startAgentChat());
}

document.addEventListener('DOMContentLoaded', loadAgentChat);
document.addEventListener('livewire:navigated', loadAgentChat);
