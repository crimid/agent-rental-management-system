<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'tenant') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user']['id'];
$message_sent = '';
$error = '';

// Get tenant's assigned agent (if any)
$tenant_query = mysqli_prepare($conn, "SELECT t.house_id, h.created_by as assigned_agent_id FROM tenants t LEFT JOIN houses h ON t.house_id = h.id WHERE t.user_id = ?");
mysqli_stmt_bind_param($tenant_query, "i", $user_id);
mysqli_stmt_execute($tenant_query);
$tenant_result = mysqli_stmt_get_result($tenant_query);
$tenant = mysqli_fetch_assoc($tenant_result);
$assigned_agent_id = $tenant['assigned_agent_id'] ?? null;
mysqli_stmt_close($tenant_query);

// Handle sending message to selected agent
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $selected_agent_id = intval($_POST['agent_id']);
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);

    if (empty($selected_agent_id)) {
        $error = "Please select an agent to contact.";
    } elseif (empty($subject) || empty($message)) {
        $error = "Please fill all fields.";
    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO messages (sender_id, receiver_id, subject, message, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        mysqli_stmt_bind_param($stmt, "iiss", $user_id, $selected_agent_id, $subject, $message);
        if (mysqli_stmt_execute($stmt)) {
            $message_sent = "Message sent to agent successfully.";
        } else {
            $error = "Error: " . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    }
}

// Get all active agents
$agents_query = mysqli_query($conn, "
    SELECT id, name, email, phone, profile_image, 
           (SELECT COUNT(*) FROM houses WHERE created_by = users.id) as house_count,
           (SELECT COUNT(*) FROM tenants t JOIN houses h ON t.house_id = h.id WHERE h.created_by = users.id) as tenant_count
    FROM users 
    WHERE role = 'agent' AND status = 'active'
    ORDER BY name ASC
");

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4">Contact Agent</h2>

        <?php if ($message_sent): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i> <?= $message_sent ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Agents List Section -->
            <div class="col-md-5 mb-4">
                <div class="card agents-card h-100">
                    <div class="card-header">
                        <h5><i class="fas fa-user-tie"></i> Available Agents</h5>
                        <small>Select an agent to contact</small>
                    </div>
                    <div class="card-body p-0">
                        <?php if (mysqli_num_rows($agents_query) > 0): ?>
                            <div class="agents-list">
                                <?php while ($agent = mysqli_fetch_assoc($agents_query)): ?>
                                    <div class="agent-item <?= ($assigned_agent_id == $agent['id']) ? 'assigned-agent' : '' ?>" 
                                         onclick="selectAgent(<?= $agent['id'] ?>, '<?= htmlspecialchars($agent['name']) ?>')">
                                        <div class="agent-avatar">
                                            <?php if ($agent['profile_image']): ?>
                                                <img src="<?= htmlspecialchars($agent['profile_image']) ?>" alt="<?= htmlspecialchars($agent['name']) ?>">
                                            <?php else: ?>
                                                <div class="avatar-placeholder" style="background: linear-gradient(135deg, #c9a84c, #a8752a);">
                                                    <?= strtoupper(substr($agent['name'], 0, 2)) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="agent-info">
                                            <h6 class="agent-name">
                                                <?= htmlspecialchars($agent['name']) ?>
                                                <?php if ($assigned_agent_id == $agent['id']): ?>
                                                    <span class="badge bg-warning ms-2">Your Agent</span>
                                                <?php endif; ?>
                                            </h6>
                                            <div class="agent-details">
                                                <span><i class="fas fa-envelope"></i> <?= htmlspecialchars($agent['email']) ?></span>
                                                <span><i class="fas fa-phone"></i> <?= htmlspecialchars($agent['phone'] ?: 'N/A') ?></span>
                                                <span><i class="fas fa-home"></i> <?= $agent['house_count'] ?> Properties</span>
                                            </div>
                                        </div>
                                        <div class="agent-select-indicator">
                                            <i class="fas fa-chevron-right"></i>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-user-tie fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No agents available at the moment.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Message Form Section -->
            <div class="col-md-7 mb-4">
                <div class="card message-card">
                    <div class="card-header">
                        <h5><i class="fas fa-paper-plane"></i> Send Message</h5>
                        <small id="selectedAgentDisplay">Select an agent from the list</small>
                    </div>
                    <div class="card-body">
                        <form method="post" id="messageForm">
                            <input type="hidden" name="agent_id" id="selectedAgentId" required>
                            
                            <div class="mb-3">
                                <label class="form-label">Subject</label>
                                <input type="text" name="subject" class="form-control" 
                                       placeholder="e.g., Question about my lease, Maintenance request, etc." required>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Message</label>
                                <textarea name="message" class="form-control" rows="5" 
                                          placeholder="Type your message here..." required></textarea>
                                <small class="text-muted" id="charCount">0 characters</small>
                            </div>
                            
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> Your message will be sent directly to the selected agent. They will respond via the Messages section.
                            </div>
                            
                            <button type="submit" name="send_message" class="btn btn-primary btn-send" id="sendBtn" disabled>
                                <i class="fas fa-paper-plane"></i> Send Message
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Tips -->
        <div class="row">
            <div class="col-12">
                <div class="card tips-card">
                    <div class="card-header">
                        <h5><i class="fas fa-lightbulb"></i> Quick Tips</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="tip-item">
                                    <i class="fas fa-home"></i>
                                    <h6>House Issues</h6>
                                    <p>Report maintenance issues, repairs, or concerns about your property.</p>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="tip-item">
                                    <i class="fas fa-file-signature"></i>
                                    <h6>Lease Questions</h6>
                                    <p>Ask about lease terms, renewals, or contract clarifications.</p>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="tip-item">
                                    <i class="fas fa-credit-card"></i>
                                    <h6>Payment Inquiries</h6>
                                    <p>Questions about rent, deposits, or payment methods.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Agents List Styles */
.agents-card .card-header, .message-card .card-header, .tips-card .card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95)) !important;
    border-bottom: 1px solid rgba(212,175,55,0.3) !important;
}

.agents-card .card-header h5, .message-card .card-header h5, .tips-card .card-header h5 {
    color: #f5d98b !important;
    margin-bottom: 5px;
}

.agents-card .card-header small, .message-card .card-header small {
    color: rgba(245,217,139,0.7) !important;
    font-size: 12px;
}

.agents-list {
    max-height: 500px;
    overflow-y: auto;
}

.agent-item {
    display: flex;
    align-items: center;
    padding: 15px 20px;
    border-bottom: 1px solid rgba(212,175,55,0.1);
    cursor: pointer;
    transition: all 0.3s ease;
    background: rgba(255,255,255,0.05);
}

.agent-item:hover {
    background: rgba(212,175,55,0.1);
    transform: translateX(5px);
}

.agent-item.assigned-agent {
    background: rgba(212,175,55,0.15);
    border-left: 3px solid #c9a84c;
}

.agent-item.selected {
    background: rgba(212,175,55,0.25);
    border-left: 3px solid #c9a84c;
}

.agent-avatar {
    width: 55px;
    height: 55px;
    border-radius: 50%;
    overflow: hidden;
    margin-right: 15px;
    flex-shrink: 0;
}

.agent-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.avatar-placeholder {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 18px;
    color: white;
}

.agent-info {
    flex: 1;
}

.agent-name {
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin-bottom: 5px;
}

.agent-details {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    font-size: 12px;
    color: #666;
}

.agent-details span i {
    margin-right: 4px;
    color: #c9a84c;
    font-size: 11px;
}

.agent-select-indicator {
    color: #c9a84c;
    opacity: 0;
    transition: opacity 0.3s;
}

.agent-item:hover .agent-select-indicator,
.agent-item.selected .agent-select-indicator {
    opacity: 1;
}

/* Message Form Styles */
.message-card {
    background: rgba(255,255,255,0.95) !important;
}

.form-label {
    color: #333 !important;
    font-weight: 600;
}

.form-control {
    background: rgba(248,249,250,0.95) !important;
    border: 1.5px solid rgba(201,168,76,0.3) !important;
    color: #333 !important;
}

.form-control:focus {
    border-color: #c9a84c !important;
    box-shadow: 0 0 0 3px rgba(201,168,76,0.2) !important;
    background: #fff !important;
}

.btn-send {
    background: linear-gradient(135deg, #1a1625, #2d2445) !important;
    border: 1px solid rgba(201,168,76,0.45) !important;
    color: #f5d98b !important;
    padding: 12px 30px;
    font-weight: 600;
}

.btn-send:hover:not(:disabled) {
    background: linear-gradient(135deg, #c9a84c, #a8752a) !important;
    color: #fff !important;
    transform: translateY(-2px);
}

.btn-send:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* Tips Card */
.tips-card {
    background: rgba(255,255,255,0.95) !important;
}

.tip-item {
    text-align: center;
    padding: 15px;
}

.tip-item i {
    font-size: 32px;
    color: #c9a84c;
    margin-bottom: 10px;
}

.tip-item h6 {
    font-weight: 600;
    margin-bottom: 8px;
    color: #333;
}

.tip-item p {
    font-size: 13px;
    color: #666;
    margin: 0;
}

/* Alert Styles */
.alert-success {
    background: rgba(6,214,160,0.15) !important;
    border: 1px solid rgba(6,214,160,0.4) !important;
    color: #065f46 !important;
}

.alert-danger {
    background: rgba(229,85,85,0.12) !important;
    border: 1px solid rgba(229,85,85,0.4) !important;
    color: #7f1d1d !important;
}

.alert-info {
    background: rgba(72,149,239,0.12) !important;
    border: 1px solid rgba(72,149,239,0.35) !important;
    color: #1e3a5f !important;
}

/* Scrollbar */
.agents-list::-webkit-scrollbar {
    width: 5px;
}

.agents-list::-webkit-scrollbar-track {
    background: rgba(0,0,0,0.05);
    border-radius: 10px;
}

.agents-list::-webkit-scrollbar-thumb {
    background: rgba(201,168,76,0.5);
    border-radius: 10px;
}

/* Responsive */
@media (max-width: 768px) {
    .agent-details {
        flex-direction: column;
        gap: 5px;
    }
    
    .agent-avatar {
        width: 45px;
        height: 45px;
    }
    
    .agent-name {
        font-size: 14px;
    }
}
</style>

<script>
let selectedAgentId = null;
let selectedAgentName = null;

function selectAgent(agentId, agentName) {
    // Update selected agent
    selectedAgentId = agentId;
    selectedAgentName = agentName;
    
    // Update hidden input
    document.getElementById('selectedAgentId').value = agentId;
    
    // Update UI
    document.querySelectorAll('.agent-item').forEach(item => {
        item.classList.remove('selected');
    });
    
    // Find and highlight the clicked agent item
    const agentItems = document.querySelectorAll('.agent-item');
    for (let i = 0; i < agentItems.length; i++) {
        if (agentItems[i].innerHTML.includes(agentName)) {
            agentItems[i].classList.add('selected');
            break;
        }
    }
    
    // Update display message
    document.getElementById('selectedAgentDisplay').innerHTML = `Sending to: <strong>${agentName}</strong>`;
    
    // Enable send button
    document.getElementById('sendBtn').disabled = false;
}

// Character counter for message
document.querySelector('textarea[name="message"]').addEventListener('input', function() {
    const count = this.value.length;
    document.getElementById('charCount').textContent = count + ' characters';
});

// Form validation
document.getElementById('messageForm').addEventListener('submit', function(e) {
    if (!selectedAgentId) {
        e.preventDefault();
        alert('Please select an agent to contact.');
        return false;
    }
    
    const subject = document.querySelector('input[name="subject"]').value.trim();
    const message = document.querySelector('textarea[name="message"]').value.trim();
    
    if (!subject || !message) {
        e.preventDefault();
        alert('Please fill in both subject and message.');
        return false;
    }
    
    // Disable button to prevent double submission
    const btn = document.getElementById('sendBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
});

// Auto-resize textarea
const textarea = document.querySelector('textarea');
if (textarea) {
    textarea.style.minHeight = '120px';
    textarea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = this.scrollHeight + 'px';
    });
}

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(alert => {
    setTimeout(() => {
        alert.style.transition = 'opacity 0.6s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 600);
    }, 5000);
});
</script>

<?php include("includes/footer.php"); ?>