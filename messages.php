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
$selected_agent_id = isset($_GET['agent']) ? intval($_GET['agent']) : 0;

// Get all active agents
$agents_query = mysqli_query($conn, "
    SELECT id, name, email, phone, 
           (SELECT COUNT(*) FROM houses WHERE created_by = users.id) as property_count
    FROM users 
    WHERE role = 'agent' AND status = 'active'
    ORDER BY name ASC
");

// Get tenant's assigned agent (if any)
$tenant_query = mysqli_prepare($conn, "SELECT t.house_id, h.created_by as assigned_agent_id FROM tenants t LEFT JOIN houses h ON t.house_id = h.id WHERE t.user_id = ?");
mysqli_stmt_bind_param($tenant_query, "i", $user_id);
mysqli_stmt_execute($tenant_query);
$tenant_result = mysqli_stmt_get_result($tenant_query);
$tenant = mysqli_fetch_assoc($tenant_result);
$assigned_agent_id = $tenant['assigned_agent_id'] ?? null;
mysqli_stmt_close($tenant_query);

// If no agent selected and there's an assigned agent, default to that
if ($selected_agent_id == 0 && $assigned_agent_id) {
    $selected_agent_id = $assigned_agent_id;
}

// Get selected agent info
$selected_agent = null;
if ($selected_agent_id > 0) {
    $agent_info_query = mysqli_prepare($conn, "SELECT id, name, email, phone FROM users WHERE id = ? AND role = 'agent'");
    mysqli_stmt_bind_param($agent_info_query, "i", $selected_agent_id);
    mysqli_stmt_execute($agent_info_query);
    $agent_info_result = mysqli_stmt_get_result($agent_info_query);
    $selected_agent = mysqli_fetch_assoc($agent_info_result);
    mysqli_stmt_close($agent_info_query);
}

// Handle sending message
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $receiver_id = intval($_POST['agent_id']);
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);

    if (empty($receiver_id)) {
        $error = "Please select an agent to message.";
    } elseif (empty($subject) || empty($message)) {
        $error = "Please fill all fields.";
    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO messages (sender_id, receiver_id, subject, message, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        mysqli_stmt_bind_param($stmt, "iiss", $user_id, $receiver_id, $subject, $message);
        if (mysqli_stmt_execute($stmt)) {
            $message_sent = "Message sent successfully.";
            // Clear form
            $_POST = array();
        } else {
            $error = "Error: " . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    }
}

// Fetch conversation with selected agent
$conversation = [];
if ($selected_agent_id > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT m.*, 
               CASE WHEN m.sender_id = ? THEN 'sent' ELSE 'received' END as direction,
               u.name as sender_name
        FROM messages m
        LEFT JOIN users u ON m.sender_id = u.id
        WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
        ORDER BY created_at ASC
    ");
    mysqli_stmt_bind_param($stmt, "iiiii", $user_id, $user_id, $selected_agent_id, $selected_agent_id, $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $conversation[] = $row;
    }
    mysqli_stmt_close($stmt);
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4"><i class="fas fa-envelope"></i> Messages</h2>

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
            <!-- Agents List Sidebar -->
            <div class="col-md-4 mb-4">
                <div class="card agents-list-card h-100">
                    <div class="card-header">
                        <h5><i class="fas fa-user-tie"></i> Agents</h5>
                        <small>Click on an agent to chat</small>
                    </div>
                    <div class="card-body p-0">
                        <?php if (mysqli_num_rows($agents_query) > 0): ?>
                            <div class="agents-list">
                                <?php while ($agent = mysqli_fetch_assoc($agents_query)): ?>
                                    <a href="?agent=<?= $agent['id'] ?>" class="agent-item-link">
                                        <div class="agent-item <?= ($selected_agent_id == $agent['id']) ? 'active' : '' ?> <?= ($assigned_agent_id == $agent['id']) ? 'assigned' : '' ?>">
                                            <div class="agent-avatar">
                                                <div class="avatar-placeholder">
                                                    <?= strtoupper(substr($agent['name'], 0, 2)) ?>
                                                </div>
                                            </div>
                                            <div class="agent-info">
                                                <div class="agent-name">
                                                    <?= htmlspecialchars($agent['name']) ?>
                                                    <?php if ($assigned_agent_id == $agent['id']): ?>
                                                        <span class="badge bg-warning ms-1">Your Agent</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="agent-details">
                                                    <span><i class="fas fa-envelope"></i> <?= htmlspecialchars($agent['email']) ?></span>
                                                    <span><i class="fas fa-phone"></i> <?= htmlspecialchars($agent['phone'] ?: 'N/A') ?></span>
                                                    <span><i class="fas fa-home"></i> <?= $agent['property_count'] ?> properties</span>
                                                </div>
                                            </div>
                                            <?php if ($selected_agent_id == $agent['id']): ?>
                                                <div class="active-indicator">
                                                    <i class="fas fa-comment-dots"></i>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </a>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-user-tie fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No agents available.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Chat Area -->
            <div class="col-md-8 mb-4">
                <div class="card chat-card">
                    <div class="card-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5>
                                <?php if ($selected_agent): ?>
                                    <i class="fas fa-comments"></i> Chat with <?= htmlspecialchars($selected_agent['name']) ?>
                                <?php else: ?>
                                    <i class="fas fa-comments"></i> Select an Agent
                                <?php endif; ?>
                            </h5>
                            <?php if ($selected_agent): ?>
                                <small class="text-muted">
                                    <i class="fas fa-circle" style="color: #10b981; font-size: 8px;"></i> Online
                                </small>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ($selected_agent): ?>
                        <!-- Message History -->
                        <div class="chat-messages" id="chatMessages">
                            <?php if (empty($conversation)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-comment-dots fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">No messages yet. Start a conversation!</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($conversation as $msg): ?>
                                    <div class="message-bubble <?= $msg['direction'] == 'sent' ? 'sent' : 'received' ?>">
                                        <div class="message-content">
                                            <div class="message-text"><?= nl2br(htmlspecialchars($msg['message'])) ?></div>
                                            <div class="message-time"><?= date('d M Y, H:i', strtotime($msg['created_at'])) ?></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <!-- New Message Form -->
                        <div class="chat-input-area">
                            <form method="post" id="messageForm">
                                <input type="hidden" name="agent_id" value="<?= $selected_agent_id ?>">
                                <div class="input-group">
                                    <input type="text" name="subject" class="form-control" 
                                           placeholder="Subject..." style="width: 25%;" required>
                                    <textarea name="message" class="form-control" 
                                              placeholder="Type your message here..." rows="1" required></textarea>
                                    <button type="submit" name="send_message" class="btn btn-primary">
                                        <i class="fas fa-paper-plane"></i> Send
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="card-body text-center py-5">
                            <i class="fas fa-comment-dots fa-4x text-muted mb-3"></i>
                            <h5>No Agent Selected</h5>
                            <p class="text-muted">Please select an agent from the left panel to start messaging.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Agents List Styles */
.agents-list-card .card-header, .chat-card .card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95)) !important;
    border-bottom: 1px solid rgba(212,175,55,0.3) !important;
}

.agents-list-card .card-header h5, .chat-card .card-header h5 {
    color: #f5d98b !important;
    margin-bottom: 5px;
}

.agents-list-card .card-header small, .chat-card .card-header small {
    color: rgba(245,217,139,0.7) !important;
    font-size: 12px;
}

.agents-list {
    max-height: 500px;
    overflow-y: auto;
}

.agent-item-link {
    text-decoration: none;
    display: block;
}

.agent-item {
    display: flex;
    align-items: center;
    padding: 15px 20px;
    border-bottom: 1px solid rgba(212,175,55,0.1);
    transition: all 0.3s ease;
    background: rgba(255,255,255,0.05);
    cursor: pointer;
}

.agent-item:hover {
    background: rgba(212,175,55,0.1);
    transform: translateX(5px);
}

.agent-item.active {
    background: rgba(212,175,55,0.2);
    border-left: 3px solid #c9a84c;
}

.agent-item.assigned {
    background: rgba(212,175,55,0.1);
    border-left: 3px solid rgba(212,175,55,0.5);
}

.agent-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    overflow: hidden;
    margin-right: 15px;
    flex-shrink: 0;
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
    background: linear-gradient(135deg, #c9a84c, #a8752a);
}

.agent-info {
    flex: 1;
}

.agent-name {
    font-size: 15px;
    font-weight: 600;
    color: #333;
    margin-bottom: 5px;
}

.agent-details {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    font-size: 11px;
    color: #666;
}

.agent-details span i {
    margin-right: 3px;
    color: #c9a84c;
}

.active-indicator {
    color: #c9a84c;
    font-size: 18px;
}

/* Chat Styles */
.chat-messages {
    height: 450px;
    overflow-y: auto;
    padding: 20px;
    background: rgba(248,249,250,0.5);
}

.message-bubble {
    display: flex;
    margin-bottom: 20px;
    animation: fadeInUp 0.3s ease;
}

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.message-bubble.sent {
    justify-content: flex-end;
}

.message-bubble.received {
    justify-content: flex-start;
}

.message-content {
    max-width: 70%;
    padding: 12px 16px;
    border-radius: 18px;
    position: relative;
}

.message-bubble.sent .message-content {
    background: linear-gradient(135deg, #1a1625, #2d2445);
    color: #f5d98b;
    border-bottom-right-radius: 5px;
}

.message-bubble.received .message-content {
    background: rgba(255,255,255,0.95);
    color: #333;
    border: 1px solid rgba(212,175,55,0.2);
    border-bottom-left-radius: 5px;
}

.message-text {
    font-size: 14px;
    line-height: 1.4;
    word-wrap: break-word;
}

.message-time {
    font-size: 10px;
    margin-top: 5px;
    opacity: 0.7;
}

/* Chat Input Area */
.chat-input-area {
    padding: 15px 20px;
    border-top: 1px solid rgba(212,175,55,0.15);
    background: rgba(255,255,255,0.9);
}

.chat-input-area .input-group {
    gap: 10px;
}

.chat-input-area .form-control {
    background: rgba(248,249,250,0.95) !important;
    border: 1.5px solid rgba(201,168,76,0.3) !important;
}

.chat-input-area .form-control:focus {
    border-color: #c9a84c !important;
    box-shadow: 0 0 0 3px rgba(201,168,76,0.15) !important;
}

.chat-input-area input[name="subject"] {
    width: 25%;
}

.chat-input-area textarea {
    flex: 1;
    resize: none;
    overflow-y: hidden;
}

.chat-input-area .btn-primary {
    background: linear-gradient(135deg, #1a1625, #2d2445) !important;
    border: 1px solid rgba(201,168,76,0.45) !important;
    color: #f5d98b !important;
    padding: 10px 20px;
}

.chat-input-area .btn-primary:hover {
    background: linear-gradient(135deg, #c9a84c, #a8752a) !important;
    color: #fff !important;
}

/* Scrollbar */
.agents-list::-webkit-scrollbar,
.chat-messages::-webkit-scrollbar {
    width: 5px;
}

.agents-list::-webkit-scrollbar-track,
.chat-messages::-webkit-scrollbar-track {
    background: rgba(0,0,0,0.05);
    border-radius: 10px;
}

.agents-list::-webkit-scrollbar-thumb,
.chat-messages::-webkit-scrollbar-thumb {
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
        width: 40px;
        height: 40px;
    }
    
    .agent-name {
        font-size: 13px;
    }
    
    .chat-input-area .input-group {
        flex-direction: column;
    }
    
    .chat-input-area input[name="subject"] {
        width: 100%;
    }
    
    .chat-messages {
        height: 350px;
    }
}
</style>

<script>
// Auto-scroll to bottom of chat
const chatMessages = document.getElementById('chatMessages');
if (chatMessages) {
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

// Auto-resize textarea
const textarea = document.querySelector('.chat-input-area textarea');
if (textarea) {
    textarea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = (this.scrollHeight) + 'px';
    });
}

// Form validation
document.getElementById('messageForm')?.addEventListener('submit', function(e) {
    const subject = this.querySelector('input[name="subject"]').value.trim();
    const message = this.querySelector('textarea[name="message"]').value.trim();
    
    if (!subject || !message) {
        e.preventDefault();
        alert('Please fill in both subject and message.');
        return false;
    }
    
    // Disable button to prevent double submission
    const btn = this.querySelector('button[type="submit"]');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
});

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(alert => {
    setTimeout(() => {
        alert.style.transition = 'opacity 0.6s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 600);
    }, 5000);
});

// Refresh chat periodically (every 30 seconds)
if (chatMessages && <?= $selected_agent_id ?>) {
    setInterval(function() {
        location.reload();
    }, 30000);
}
</script>

<?php include("includes/footer.php"); ?>