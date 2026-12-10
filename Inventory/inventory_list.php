<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('admin'); // only admins can access

require_once '../Database/db_connection.php';

$database = new Database();
$db = $database->getConnect();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RCH Water - Product Inventory</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/jquery.dataTables.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }

        .page-container {
            height: 100vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Main content area that will scroll */
        .content-wrapper {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Table container with scroll */
        .table-scroll-container {
            overflow-y: auto;
            overflow-x: auto;
            flex: 1;
        }
    </style>
</head>


<body class="bg-gray-50">
    <div class="flex h-screen overflow-hidden">
        <!-- Sidebar -->
        <script src="../Admin/includes/sidebar.js"></script>

        <!-- Main Content -->
        <div class="flex-1 ml-20 group-hover:ml-64 transition-all duration-300 ease-in-out overflow-hidden">
            <div class="page-container">
                <!-- Header -->
                <?php
                $pageTitle = "Inventory";
                $pageSubtitle = "View and manage inventory levels and product details.";
                include '../Admin/includes/header.php';
                ?>

                <!-- Content Wrapper -->
                <div class="content-wrapper p-3">
                    <!-- Search and Buttons - Fixed -->
                    <div class="flex items-center gap-2 mb-4 flex-shrink-0">
                        <div class="flex-1 relative">
                            <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                            <input
                                type="text"
                                id="searchInput"
                                placeholder="Search by Item, Quantity, or Price..."
                                class="w-full pl-10 pr-4 py-2 font-light border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                                oninput="searchCards()">

                        </div>
                        <button
                            onclick="addItemModal()"
                            class="bg-gradient-to-br from-blue-400 to-blue-600 hover:from-blue-500 hover:to-blue-700 text-white px-6 py-2 rounded-lg font-semibold shadow-md transition">
                            <i class="fas fa-plus mr-2"></i> Add Item
                        </button>


                    </div>

                    <!-- Content Area -->
                    <div class=" p-6 bg-white rounded-lg shadow-lg ring-3 ring-gray-200 flex flex-col overflow-hidden flex-1">
                        <!-- Filter Tabs -->
                        <div class="flex gap-3 mb-6 flex-wrap">
                            <button id="allTab"
                                class="px-4 py-2 rounded-full border-none cursor-pointer font-semibold transition-all duration-300 bg-blue-600 text-white"
                                onclick="filterTab(this)">
                                <i class="fas fa-th-large mr-2"></i>All
                            </button>
                            <button
                                class="px-4 py-2 rounded-full border-none cursor-pointer font-semibold transition-all duration-300 bg-blue-50 text-blue-500 hover:bg-gray-200"
                                onclick="filterTab(this)">
                                <i class="fas fa-concierge-bell mr-2"></i>Services
                            </button>
                            <button
                                class="px-4 py-2 rounded-full border-none cursor-pointer font-semibold transition-all duration-300 bg-blue-50 text-blue-500 hover:bg-gray-200"
                                onclick="filterTab(this)">
                                <i class="fas fa-water mr-2"></i>Gallons
                            </button>
                            <button
                                class="px-4 py-2 rounded-full border-none cursor-pointer font-semibold transition-all duration-300 bg-blue-50 text-blue-500 hover:bg-gray-200"
                                onclick="filterTab(this)">
                                <i class="fas fa-box-open mr-2"></i>Accessories
                            </button>
                            <button
                                class="px-4 py-2 rounded-full border-none cursor-pointer font-semibold transition-all duration-300 bg-blue-50 text-blue-500 hover:bg-gray-200"
                                onclick="filterTab(this)">
                                <i class="fas fa-ellipsis-h mr-2"></i>Others
                            </button>

                        </div>

                        <!-- Cards -->
                        <div class="flex flex-col overflow-hidden flex-1">
                            <!-- Scroll wrapper -->
                            <div class="table-scroll-container">

                                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
                                    <?php
                                    require_once '../Database/db_connection.php';
                                    $database = new Database();
                                    $db = $database->getConnect();
                                    $query = "
                                        SELECT 
                                            i.item_id,
                                            i.item_name,
                                            i.item_image,
                                            i.price,
                                            i.category,
                                            i.for_sale,
                                            i.total_quantity AS quantity,
                                            i.damaged_quantity AS damaged
                                        FROM inventory i
                                        ORDER BY 
                                            CASE WHEN i.category = 'services' THEN 0 ELSE 1 END,
                                            i.item_name ASC
                                    ";

                                    $stmt = $db->prepare($query);
                                    $stmt->execute();

                                    if ($stmt->rowCount() > 0) {
                                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                            $item_id = htmlspecialchars($row['item_id']);
                                            $item_name = htmlspecialchars($row['item_name']);
                                            $quantity = (int)$row['quantity'];
                                            $damaged = (int)($row['damaged'] ?? 0);
                                            $category = htmlspecialchars($row['category']);
                                            $price = number_format((float)$row['price'], 2);
                                            $item_image = htmlspecialchars($row['item_image']);
                                            $forSale = htmlspecialchars($row['for_sale']);

                                            // Stock status logic
                                            if ($quantity > 20) {
                                                $status = "In Stock";
                                                $statusColor = "text-green-600 bg-green-100";
                                            } elseif ($quantity > 0) {
                                                $status = "Low Stock";
                                                $statusColor = "text-yellow-600 bg-yellow-100";
                                            } else {
                                                $status = "Out of Stock";
                                                $statusColor = "text-red-600 bg-red-100";
                                            }

                                            echo '
                                            <div class="inventory-card bg-white border border-gray-200 rounded-xl shadow-md hover:shadow-lg transition p-4 flex flex-col items-center" 
                                                data-item-id="' . $item_id . '"
                                                data-price="' . (float)$row['price'] . '"
                                                data-category="' . strtolower($category) . '"
                                                data-for-sale="' . $forSale . '">
                                                <img src="../Assets/' . $item_image . '" alt="' . $item_name . '" class="w-24 h-24 object-cover rounded-lg mb-3">
                                                <h2 class="text-lg font-semibold text-gray-800 text-center mb-1">' . $item_name . '</h2>
                                                ' . (strtolower($category) === 'services' ? '' : '
                                                <p class="text-sm text-gray-600 mb-1">
                                                    Quantity: <span class="js-qty font-medium">' . $quantity . '</span>
                                                </p>
                                                ' . ($damaged > 0 ? '<p class="text-xs text-red-600 mb-1"><i class="fas fa-triangle-exclamation mr-1"></i>Damaged: <span class="font-semibold">' . $damaged . '</span></p>' : '') . '
                                                ') . '
                                                <p class="text-sm text-gray-600 mb-1">Price: <span class="js-price font-medium text-blue-600">₱' . $price . '</span></p>
                                                ' . (strtolower($category) === 'services' ? '' : '
                                                <p class="js-status text-sm font-semibold ' . $statusColor . ' px-3 py-1 rounded-full mb-3">
                                                    ' . $status . '
                                                </p>
                                                ') . '
                                                <div class="flex gap-3">
                                                    <button class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-1 rounded-md text-sm font-medium shadow" onclick="editItem(' . $item_id . ', this)">
                                                        <i class="fas fa-edit mr-1"></i>Edit
                                                    </button>
                                                    <button class="bg-red-500 hover:bg-red-600 text-white px-4 py-1 rounded-md text-sm font-medium shadow" onclick="deleteItem(' . $item_id . ')">
                                                        <i class="fas fa-trash mr-1"></i>Delete
                                                    </button>
                                                </div>
                                            </div>';
                                        }
                                    } else {
                                        echo '<p class="text-gray-500 text-center col-span-full">No items found in inventory.</p>';
                                    }
                                    ?>
                                </div>



                            </div>
                        </div>
                    </div>


                </div>
            </div>

        </div>
    </div>
    </div>
    <script src="../Admin/includes/admin_toast.js"></script>

    <script>
        // Block "-", "+", "e" in number inputs
        function blockInvalidNumberKeys(e) {
            if (['-', '+', 'e', 'E'].includes(e.key)) {
                e.preventDefault();
            }
        }

        // Validate price (also catches paste / manual edits)
        function isValidPrice(value) {
            const num = parseFloat(value);
            return !isNaN(num) && num >= 0;
        }

        function searchCards() {
            const input = document.getElementById("searchInput");
            const filter = input.value.toLowerCase();
            const cards = document.querySelectorAll(".inventory-card");
            let matchFound = false;

            cards.forEach(card => {
                const text = card.textContent.toLowerCase();
                if (filter === "" || text.includes(filter)) {
                    card.style.display = "";
                    matchFound = true;
                } else {
                    card.style.display = "none";
                }
            });

            // Check if message element already exists
            let message = document.getElementById("noMatchMessage");
            if (!message) {
                message = document.createElement("p");
                message.id = "noMatchMessage";
                message.className = "text-gray-500 text-center col-span-full mt-4";
                const grid = document.querySelector(".grid");
                grid.appendChild(message);
            }

            // Update message visibility
            if (matchFound) {
                message.textContent = "";
                message.style.display = "none";
            } else {
                message.textContent = "No matching items found.";
                message.style.display = "block";
            }
        }


        // Filter Function
        function filterTab(button) {
            document.querySelectorAll('button[onclick="filterTab(this)"]').forEach(btn => {
                btn.classList.remove('bg-blue-600', 'text-white', 'no-hover');
                btn.classList.add('bg-blue-50', 'text-blue-500', 'hover:bg-gray-200');
            });

            // Set active tab
            button.classList.remove('bg-blue-50', 'text-blue-500', 'hover:bg-gray-200');
            button.classList.add('bg-blue-600', 'text-white', 'no-hover');

            // Get filter type
            const filter = button.textContent.trim();
            const cards = document.querySelectorAll('.inventory-card');

            cards.forEach(card => {
                const category = (card.getAttribute('data-category') || '').toLowerCase();
                let show = false;

                if (filter === "All") {
                    show = true;
                } else if (filter === "Services" && category === "services") {
                    show = true;
                } else if (filter === "Gallons" && category === "gallon") {
                    show = true;
                } else if (filter === "Accessories" && category === "accessories") {
                    show = true;
                } else if (filter === "Others" && category === "others") {
                    show = true;
                }

                card.style.display = show ? "" : "none";
            });
        }

        //edit item modal

        
            function editItem(itemId, button) {
            const card = button.closest('.inventory-card');

            const name = card.querySelector('h2').innerText;
            const category = card.getAttribute('data-category');
            const forSale = card.getAttribute('data-for-sale') === "1";

            const isRefill = name.toLowerCase().includes("refill") ||
                            category.toLowerCase() === "services";

            // Get quantity only if the item has a quantity field
            const quantityElement = card.querySelector('.js-qty');
            const quantity = quantityElement ? quantityElement.innerText : 0;

            // Get price regardless of category
            const priceElement = Array.from(card.querySelectorAll('p'))
                .find(p => p.textContent.includes('Price:'));

            const price = card.dataset.price || '0.00';

            const modal = document.createElement('div');
            modal.className = "fixed inset-0 bg-black bg-opacity-50 flex justify-center items-center z-50";

            const qtyField = isRefill ? '' : `
                <div class="w-full mb-4">

                    <div class="flex items-center justify-between mb-3">
                        <span class="font-medium text-blue-500">Quantity:</span>
                        <p class="text-sm text-gray-700">
                            Current:
                            <span id="currentQty${itemId}" class="font-semibold text-blue-500">${quantity}</span>
                        </p>
                    </div>

                    <div class="flex justify-center mb-3">
                        <div class="flex items-center gap-3 bg-gray-50 px-4 py-2 rounded-lg shadow-sm border border-gray-200">

                            <button type="button" onclick="changeQtyToAdd(${itemId}, -1)"
                                class="bg-gray-200 hover:bg-gray-300 text-lg w-8 h-8 rounded-full font-bold">−</button>

                            <input
                                type="number"
                                id="qtyToAdd${itemId}"
                                value="0"
                                min="0"
                                max="100"
                                onkeydown="blockInvalidNumberKeys(event)"
                                class="w-20 text-center border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 font-medium"
                                oninput="limitManualQty(${itemId})"
                            />

                            <button type="button" onclick="changeQtyToAdd(${itemId}, 1)"
                                class="bg-gray-200 hover:bg-gray-300 text-lg w-8 h-8 rounded-full font-bold">+</button>

                        </div>
                    </div>

                    <p class="text-center text-sm text-gray-700 font-medium">
                        New Total:
                        <span id="totalQty${itemId}" class="text-blue-600 font-semibold">${quantity}</span>
                    </p>

                    <input type="hidden" id="editQty${itemId}" value="${quantity}">
                </div>
            `;


            const forSaleSwitch = `
        <div class="flex items-center gap-3 mb-6 w-full">
            <label class="flex items-center gap-2 font-medium text-blue-500">
                <input type="checkbox" id="editForSale${itemId}" 
                    ${forSale ? 'checked' : ''} 
                    class="w-5 h-5"/>
                For Sale
            </label>
        </div>
    `;

            modal.innerHTML = `
        <div class="bg-white rounded-xl shadow-lg w-96 p-6">
            <h2 class="text-2xl font-semibold text-blue-600 mb-4 text-center">Edit Item</h2>
            <form onsubmit="saveItem(event, ${itemId}, '${category}')" class="flex flex-col items-center">
                <span class="self-start font-medium text-blue-500 w-full mb-1">Item Name:</span>
                <input type="text" id="editName${itemId}" value="${name}"
                    class="w-full border border-gray-300 rounded-md px-3 py-2 mb-4 focus:ring-2 focus:ring-blue-500 font-medium" />

                ${qtyField}

                <div class="flex items-center gap-3 mb-4 w-full">
                    <span class="text-left font-medium text-blue-500 mr-2 w-1/3">Item Price:</span>
                    <div class="flex items-center w-2/3">
                        <span class="px-3 py-2 bg-gray-100 border border-r-0 border-gray-300 rounded-l-md text-gray-700">Php</span>
                        <input type="number" id="editPrice${itemId}" value="${price}" step="0.01" min="0"
                            onkeydown="blockInvalidNumberKeys(event)"
                            class="w-full border border-gray-300 rounded-r-md px-3 py-2 focus:ring-2 focus:ring-blue-500 font-medium" />
                    </div>
                </div>

                ${forSaleSwitch}

                <div class="flex justify-center gap-3">
                    <button type="submit" 
                        class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-md shadow text-sm font-medium">
                        <i class="fas fa-save mr-1"></i>Save
                    </button>
                    <button type="button" onclick="cancelEdit(this)"
                        class="bg-gray-400 hover:bg-gray-500 text-white px-4 py-2 rounded-md shadow text-sm font-medium">
                        <i class="fas fa-times mr-1"></i>Cancel
                    </button>
                </div>
            </form>
        </div>
    `;

            document.body.appendChild(modal);
        }

        function limitManualQty(id) {
            const input = document.getElementById(`qtyToAdd${id}`);
            let value = parseInt(input.value) || 0;

            if (value < 0) value = 0;

            if (value > 100) {
                value = 100;
                Swal.fire('Quantity Limit', 'Maximum allowed quantity is 100.', 'warning');
            }

            input.value = value;
            updateTotalQty(id);
        }


        // Change quantity buttons
        function changeQtyToAdd(id, amount) {
            const addField = document.getElementById(`qtyToAdd${id}`);
            let newValue = parseInt(addField.value || 0) + amount;

            if (newValue < 0) newValue = 0;

            // MAX 100 LIMIT
            if (newValue > 100) {
                newValue = 100;
                Swal.fire('Quantity Limit', 'Maximum allowed quantity is 100.', 'warning');
            }

            addField.value = newValue;

            updateTotalQty(id);
        }

        function updateTotalQty(id) {
            const current = parseInt(document.getElementById(`currentQty${id}`).innerText);
            const toAdd = parseInt(document.getElementById(`qtyToAdd${id}`).value || 0);
            const total = current + toAdd;

            document.getElementById(`totalQty${id}`).innerText = total;

            // update hidden final quantity sent to backend
            document.getElementById(`editQty${id}`).value = total;
        }


        // Cancel edit (close modal)
        function cancelEdit(button) {
            const modal = button.closest('.fixed');
            modal.remove();
        }

        function updateStatusBadge(card, qty) {
            const badge = card.querySelector('.js-status');
            if (!badge) return;
            let text, color;
            if (qty > 20)      { text = 'In Stock';     color = 'text-green-600 bg-green-100'; }
            else if (qty > 0)  { text = 'Low Stock';    color = 'text-yellow-600 bg-yellow-100'; }
            else               { text = 'Out of Stock'; color = 'text-red-600 bg-red-100'; }
            badge.className = `js-status text-sm font-semibold ${color} px-3 py-1 rounded-full mb-3`;
            badge.textContent = text;
        }

        function saveItem(event, itemId, category) {
            event.preventDefault();

            const newName = document.getElementById(`editName${itemId}`).value;
            const newPrice = document.getElementById(`editPrice${itemId}`).value;

            // ✅ Price validation
            if (!isValidPrice(newPrice)) {
                Swal.fire('Invalid Price', 'Price cannot be negative or empty.', 'warning');
                return;
            }

            const qtyElement = document.getElementById(`editQty${itemId}`);
            const newQty = qtyElement ? qtyElement.value : null;

            // ✅ Quantity validation
            if (newQty !== null && (isNaN(parseInt(newQty)) || parseInt(newQty) < 0)) {
                Swal.fire('Invalid Quantity', 'Quantity cannot be negative.', 'warning');
                return;
            }

            // Get for sale toggle
            const forSale = document.getElementById(`editForSale${itemId}`).checked ? 1 : 0;

            // Build POST body
            let bodyData = `item_id=${itemId}&item_name=${encodeURIComponent(newName)}&price=${newPrice}&for_sale=${forSale}`;
            if (newQty !== null) bodyData += `&quantity=${newQty}`;

            fetch('update_item.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: bodyData
                })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) {
                        Swal.fire('Error', data.message || 'Failed to update item.', 'error');
                        return;
                    }

                    // Update the card first, so it can't be skipped by an error later
                    const card = document.querySelector(`.inventory-card[data-item-id="${itemId}"]`);
                    if (card) {
                        card.querySelector('h2').innerText = newName;
                        card.dataset.price = parseFloat(newPrice);
                        card.querySelector('.js-price').innerText =
                            '₱' + parseFloat(newPrice).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

                        if (newQty !== null) {
                            const qtyEl = card.querySelector('.js-qty');
                            if (qtyEl) qtyEl.innerText = newQty;
                            updateStatusBadge(card, parseInt(newQty));
                        }
                        card.setAttribute('data-for-sale', forSale);
                    }

                    document.querySelector('.fixed.inset-0')?.remove();

                    Swal.fire({
                        icon: 'success',
                        title: 'Updated Successfully',
                        text: 'The item details have been updated.',
                        confirmButtonColor: '#3085d6',
                    });
                })
                .catch(() => Swal.fire('Error', 'Request failed.', 'error'));
        }


        // DELETE FUNCTION 
        function deleteItem(id) {
            Swal.fire({
                title: 'Confirm Deletion',
                html: `
                    <div style="display:flex; align-items:center; gap:10px;">
                        <input type="password" id="adminPass" class="swal2-input" placeholder="Enter password" style="flex:1; margin:10px;" />
                        <button type="button" id="togglePassBtn" title="Show/Hide password" style="background:transparent; border:none; cursor:pointer; color:#374151; font-size:24px;">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#9ca3af',
                confirmButtonText: 'Delete',
                didOpen: () => {
                    const popup = Swal.getPopup();
                    const btn = popup.querySelector('#togglePassBtn');
                    const input = popup.querySelector('#adminPass');

                    // Toggle show/hide password
                    btn.addEventListener('click', () => {
                        if (input.type === 'password') {
                            input.type = 'text';
                            btn.innerHTML = '<i class="fas fa-eye-slash"></i>';
                        } else {
                            input.type = 'password';
                            btn.innerHTML = '<i class="fas fa-eye"></i>';
                        }
                        input.focus();
                    });

                    // allow Enter to confirm
                    input.addEventListener('keydown', (e) => {
                        if (e.key === 'Enter') {
                            Swal.clickConfirm();
                        }
                    });

                    input.focus();
                },
                preConfirm: () => {
                    const passEl = Swal.getPopup().querySelector('#adminPass');
                    const pass = passEl ? passEl.value : '';
                    if (!pass) {
                        Swal.showValidationMessage('Password is required');
                        return false;
                    }
                    return {
                        id,
                        pass
                    };
                }
            }).then(result => {
                if (result.isConfirmed) {
                    fetch('delete_item.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify(result.value)
                        })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                Swal.fire('Deleted!', 'Item has been removed.', 'success')
                                    .then(() => location.reload());
                            } else {
                                Swal.fire('Error', data.message || 'Failed to delete item.', 'error');
                            }
                        })
                        .catch(() => Swal.fire('Error', 'Request failed.', 'error'));
                }
            });
        }

        function addItemModal() {
            // Create modal container
            const modal = document.createElement('div');
            modal.className = "fixed inset-0 bg-black bg-opacity-50 flex justify-center items-center z-50";

            // Modal content
            modal.innerHTML = `
                <div class="bg-white rounded-xl shadow-lg w-96 p-6">
                    <h2 class="text-2xl font-semibold text-blue-600 mb-4 text-center">Add New Item</h2>
                    <form id="addItemForm" class="flex flex-col items-center" enctype="multipart/form-data">
                        
                        <!-- Category -->
                        <span class="self-start text-left font-medium text-blue-500 mr-2 w-full">Category:</span>
                        <select id="addCategory" name="category" class="w-full mx-auto border border-gray-300 rounded-md px-3 py-2 mb-4 focus:ring-2 focus:ring-blue-500">
                            <option value="Gallon">Gallon</option>
                            <option value="Accessories">Accessories</option>
                            <option value="Others">Others</option>
                        </select>

                        <!-- Item Name -->
                        <span class="self-start text-left font-medium text-blue-500 mr-2 w-full">Item Name:</span>
                        <input type="text" id="addItemName" name="item_name" 
                            class="w-full mx-auto border border-gray-300 rounded-md px-3 py-2 mb-4 focus:ring-2 focus:ring-blue-500 font-medium" required />

                        <!-- Quantity -->
                        <div class="flex items-center gap-3 mb-4 w-full">
                            <span class="text-left font-medium text-blue-500 mr-2 w-1/3">Quantity:</span>
                            <div class="flex items-center gap-2 w-2/3">
                                <button type="button" onclick="adjustAddQuantity(-1)"
                                    class="bg-gray-200 hover:bg-gray-300 text-lg w-8 h-8 rounded-full font-bold">−</button>
                                <input type="number" id="addQuantity" name="quantity" value="0" min="0" max="100"
                                    onkeydown="blockInvalidNumberKeys(event)"
                                    class="w-full text-center border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500" />
                                <button type="button" onclick="adjustAddQuantity(1)"
                                    class="bg-gray-200 hover:bg-gray-300 text-lg w-8 h-8 rounded-full font-bold">+</button>
                            </div>
                        </div>

                        <!-- Price -->
                        <div class="flex items-center gap-3 mb-4 w-full">
                            <span class="text-left font-medium text-blue-500 mr-2 w-1/3">Item Price:</span>
                            <div class="flex items-center w-2/3">
                                <span class="px-3 py-2 bg-gray-100 border border-r-0 border-gray-300 rounded-l-md text-gray-700">Php</span>
                                <input type="number" id="addPrice" name="price" step="0.01" min="0"
                                    onkeydown="blockInvalidNumberKeys(event)"
                                    class="w-full border border-gray-300 rounded-r-md px-3 py-2 focus:ring-2 focus:ring-blue-500 font-medium" required />
                            </div>
                        </div>

                        <!-- Description -->
                        <span class="self-start text-left font-medium text-blue-500 mr-2 w-full">Description:</span>
                        <textarea id="addDescription" name="description" rows="2"
                            class="w-full mx-auto border border-gray-300 rounded-md px-3 py-2 mb-4 focus:ring-2 focus:ring-blue-500 font-medium"></textarea>

                        <!-- Item Image -->
                        <span class="self-start text-left font-medium text-blue-500 mr-2 w-full">Item Image:</span>
                        <input type="file" id="addItemImage" name="item_image" class="w-full border border-gray-300 rounded-md px-3 py-2 mb-4" accept="image/*" />

                        <!-- For Sale Checkbox -->
                        <div class="flex items-center gap-2 mb-6 w-full">
                            <input type="checkbox" id="addForSale" name="for_sale" value="1" checked class="w-5 h-5" />
                            <label for="addForSale" class="font-medium text-blue-500">For Sale</label>
                        </div>

                        <!-- Buttons -->
                        <div class="flex justify-center gap-3">
                            <button type="submit"
                                class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-md shadow text-sm font-medium">
                                <i class="fas fa-plus mr-1"></i>Add
                            </button>
                            <button type="button" onclick="cancelAdd(this)"
                                class="bg-gray-400 hover:bg-gray-500 text-white px-4 py-2 rounded-md shadow text-sm font-medium">
                                <i class="fas fa-times mr-1"></i>Cancel
                            </button>
                        </div>
                    </form>
                </div>
            `;

            document.body.appendChild(modal);
        }

        // Quantity adjustment function
        function adjustAddQuantity(delta) {
            const el = document.getElementById('addQuantity');
            let val = parseInt(el.value, 10) || 0;

            val += delta;

            if (val < 0) val = 0;
            if (val > 100) {
                val = 100;
                Swal.fire('Quantity Limit', 'Maximum allowed quantity is 100.', 'warning');
            }

            el.value = val;
        }


        // Cancel function
        function cancelAdd(button) {
            const modal = button.closest('.fixed');
            if (modal) modal.remove();
        }

        // Handle form submission
        document.addEventListener('submit', function(e) {
            if (e.target && e.target.id === 'addItemForm') {
                e.preventDefault();

                // ✅ Price validation
                const priceVal = document.getElementById('addPrice').value;
                if (!isValidPrice(priceVal)) {
                    Swal.fire('Invalid Price', 'Price cannot be negative or empty.', 'warning');
                    return;
                }

                // Enforce min 0 and max 100 before submitting
                const qtyInput = document.getElementById("addQuantity");
                let qty = parseInt(qtyInput.value) || 0;

                // ✅ Negative quantity check
                if (qty < 0) {
                    qtyInput.value = 0;
                    Swal.fire('Invalid Quantity', 'Quantity cannot be negative.', 'warning');
                    return;
                }

                if (qty > 100) {
                    qty = 100;
                    qtyInput.value = 100;
                    Swal.fire('Quantity Limit', 'Maximum allowed quantity is 100.', 'warning');
                    return; // stop submit if invalid
                }

                const formData = new FormData(e.target);

                fetch('add_item.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('Success', 'Item added successfully!', 'success')
                                .then(() => location.reload());
                        } else {
                            Swal.fire('Error', data.message || 'Failed to add item.', 'error');
                        }
                    })
                    .catch(() => Swal.fire('Error', 'Request failed.', 'error'));
            }
        });
    </script>
</body>
