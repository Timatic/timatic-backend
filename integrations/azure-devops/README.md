# Azure DevOps

Timatic signs in to Azure DevOps as the service principal of the Entra app it already uses for logging in (`AZURE_CLIENT_ID`, `AZURE_CLIENT_SECRET`, `AZURE_TENANT_ID`).

## Setup

1. In Azure DevOps, open **Organization settings → Users → Add users** and add the Entra app (search by its name) with access level *Basic*.
2. Add the app to the **Project Administrators** group of every project whose pushes, pull requests and comments should become suggestions; service hooks need that right.
3. In the Timatic admin panel, create an *Azure DevOps* integration and enter the organization (`contoso` for `https://dev.azure.com/contoso`).
4. Open **Projects** and **Repositories** and link them to a customer and budget.
5. On **Settings**, click **Install service hooks**. Click it again after a new project was added.

Work items are tickets as `AB#123`; commits and pull requests that mention `#123` or `AB#123` are linked to that work item.
